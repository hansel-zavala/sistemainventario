<?php

namespace Tests\Feature;

use App\Livewire\Taller\Servicio\Index;
use App\Models\IngresoTaller;
use App\Models\ServicioTaller;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServicioTallerTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** @return array<string, mixed> */
    protected function migrateFreshUsing(): array
    {
        return ['--realpath' => true, '--path' => array_values(array_filter(
            glob(database_path('migrations/*.php')),
            fn (string $path): bool => ! str_contains($path, '082647_upgrade_prestamos'),
        ))];
    }

    public function test_emitted_intake_prefills_a_service_and_both_copies_print_the_saved_data(): void
    {
        $tecnico = $this->iniciarSesionTecnico();
        $ingreso = IngresoTaller::factory()->emitido()->create([
            'departamento_nombre' => 'Catastro', 'entregado_por' => 'Ana López', 'marca' => 'Brother',
            'modelo' => 'MFC-L2710DW', 'numero_inventario' => '411010', 'numero_serie' => 'SER-05218',
            'motivo' => 'La impresora deja franjas.', 'tecnico_nombre' => 'Técnico de recepción',
        ]);

        $this->get(route('taller.servicio.index', ['ingreso' => $ingreso->id]))->assertOk()
            ->assertSee('Datos precargados del ingreso')->assertSee($ingreso->folio);
        Livewire::actingAs($tecnico)->test(Index::class)->call('nuevaHoja')
            ->set('buscarIngreso', $ingreso->folio)->assertSee($ingreso->folio)
            ->call('seleccionarIngreso', $ingreso->id)
            ->assertSet('datos.departamento', 'Catastro')->assertSet('datos.usuario', 'Ana López')
            ->assertSet('datos.modelo', 'MFC-L2710DW')->assertSet('datos.numero_serie', 'SER-05218')
            ->assertSet('datos.falla_reportada', 'La impresora deja franjas.')
            ->assertSet('datos.tecnico_asignado', 'Técnico de recepción')
            ->set('datos.entrega_en', '2026-12-07T15:30')->set('datos.trabajo_realizado', 'Se limpió el rodillo.')
            ->call('guardar')->assertHasNoErrors()->assertSee('Hoja 000001 registrada.');

        $hoja = ServicioTaller::sole();
        $this->assertSame($ingreso->id, $hoja->ingreso_id);
        $ingreso->update(['marca' => 'Marca corregida después']);
        $response = $this->get(route('taller.servicio.imprimir', $hoja))->assertOk()
            ->assertSeeInOrder(['Copia de Informática', 'Se limpió el rodillo.', 'Copia del departamento de origen', 'Se limpió el rodillo.'])
            ->assertSee('Firma y sello de quien recibe')->assertSee('Firma del jefe de Informática')
            ->assertSee('07/12/2026')->assertSee('15:30')->assertDontSee('Marca corregida después');
        $this->assertSame(2, substr_count($response->getContent(), '<strong>000001</strong>'));
    }

    public function test_manual_service_uses_its_own_numbering_and_does_not_need_an_intake(): void
    {
        $tecnico = $this->iniciarSesionTecnico();
        ServicioTaller::factory()->create();
        IngresoTaller::factory()->count(3)->emitido()->create();

        Livewire::actingAs($tecnico)->test(Index::class)->call('nuevaHoja')
            ->call('guardar')->assertHasErrors(['datos.departamento', 'datos.entrega_en', 'datos.trabajo_realizado'])
            ->set('datos.departamento', 'Tesorería')->set('datos.usuario', 'Luis Soto')
            ->set('datos.entrega_en', '2026-12-07T09:00')->set('datos.trabajo_realizado', 'Se configuró el correo institucional.')
            ->call('guardar')->assertHasNoErrors()->assertSee('Hoja 000002 registrada.')
            ->set('buscar', '000002')->assertViewHas('servicios', fn ($hojas): bool => $hojas->total() === 1);

        $hoja = ServicioTaller::query()->latest('id')->firstOrFail();
        $this->assertNull($hoja->ingreso_id);
        $this->assertSame('000002', $hoja->folio());
        $this->assertDatabaseCount('ingresos_taller', 3);
    }

    public function test_workshop_permission_and_emitted_intake_are_required_for_linking(): void
    {
        $this->get(route('taller.servicio.index'))->assertRedirect(route('login'));
        $usuario = User::factory()->create(['activo' => true]);
        $this->iniciarSesion($usuario);
        $this->get(route('taller.servicio.index'))->assertForbidden();
        $this->get(route('taller.servicio.imprimir', ServicioTaller::factory()->create()))->assertForbidden();

        $this->iniciarSesionTecnico();
        $borrador = IngresoTaller::factory()->create();
        $this->get(route('taller.servicio.index', ['ingreso' => $borrador->id]))->assertNotFound();
    }

    public function test_toolbar_filters_sorts_and_exports_all_matching_service_sheets(): void
    {
        $tecnico = $this->iniciarSesionTecnico();
        foreach (range(1, 13) as $numero) {
            ServicioTaller::factory()->create([
                'registrado_por' => $tecnico->id, 'departamento' => 'Catastro', 'tecnico_asignado' => 'Ana Ruiz',
                'usuario' => sprintf('Persona %02d', $numero), 'entrega_en' => '2026-12-07 23:59:59',
            ]);
        }
        ServicioTaller::factory()->create(['departamento' => 'Tesorería', 'usuario' => 'Persona fuera del filtro']);

        Livewire::actingAs($tecnico)->test(Index::class)
            ->assertSee('Filtros')->assertSee('Columnas')->assertSee('Exportar')->assertSee('Ordenar por Usuario')
            ->set('buscar', 'Persona')->set('departamento', 'Catastro')->set('tecnico', 'Ana Ruiz')
            ->set('desde', '2026-12-07')->set('hasta', '2026-12-07')
            ->call('sortBy', 'usuario')->assertSee('Mostrando 12 de 13 hojas encontradas')
            ->assertSee('Persona 01')->assertDontSee('Persona 13')
            ->call('sortBy', 'usuario')->assertSee('Persona 13')->assertDontSee('Persona 01')
            ->call('setVisibleColumns', ['folio', 'usuario'])->assertSet('visibleColumns', ['folio', 'usuario'])
            ->assertSee('Quitar filtro Técnico asignado: Ana Ruiz')
            ->set('hasta', '2026-12-06')->assertSee('La fecha final debe ser igual o posterior a la fecha inicial.');

        $params = ['columns' => ['folio', 'usuario'], 'buscar' => 'Persona', 'departamento' => 'Catastro',
            'tecnico' => 'Ana Ruiz', 'desde' => '2026-12-07', 'hasta' => '2026-12-07',
            'sortColumn' => 'usuario', 'sortDirection' => 'desc'];
        $this->get(route('taller.servicio.exportar', [...$params, 'format' => 'print']))->assertOk()
            ->assertSeeInOrder(['Persona 13', 'Persona 01'])->assertDontSee('Persona fuera del filtro')->assertDontSee('Ana Ruiz');
        $csv = $this->get(route('taller.servicio.exportar', [...$params, 'format' => 'csv']))->assertDownload()->streamedContent();
        $this->assertCount(14, preg_split('/\r?\n/', trim($csv)));
        $xlsx = $this->get(route('taller.servicio.exportar', [...$params, 'format' => 'xlsx']))->assertDownload()->streamedContent();
        $this->assertStringStartsWith("PK\x03\x04", $xlsx);
        $this->getJson(route('taller.servicio.exportar', [...$params, 'sortColumn' => 'token']))
            ->assertUnprocessable()->assertJsonValidationErrors('sortColumn');
    }

    private function iniciarSesionTecnico(): User
    {
        $usuario = User::factory()->create(['activo' => true]);
        $usuario->assignRole(Role::findOrCreate('Técnico'));
        $this->iniciarSesion($usuario);

        return $usuario;
    }

    private function iniciarSesion(User $usuario): void
    {
        $this->actingAs($usuario)->withSession(['auth_window' => [
            'user_id' => $usuario->id,
            'expires_at' => now()->addHour()->timestamp,
            'password' => hash('sha256', $usuario->getAuthPassword()),
        ]]);
    }
}
