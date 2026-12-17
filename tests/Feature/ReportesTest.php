<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Reportes\Generar;
use App\Livewire\Reportes\Index;
use App\Models\Departamento;
use App\Models\User;
use App\Services\Reportes\CatalogoReportes;
use App\Services\Reportes\Reporte;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReportesTest extends TestCase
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

    public function test_el_catalogo_vacio_no_ofrece_acciones_y_el_menu_respeta_el_permiso_individual(): void
    {
        $this->app->instance(CatalogoReportes::class, new CatalogoReportes([]));
        $this->get(route('reportes.index'))->assertRedirect(route('login'));
        $usuario = User::factory()->conRol()->create();
        Role::findByName(User::ROL_TECNICO)->revokePermissionTo('reportes.ver');

        $this->iniciarSesion($usuario->fresh())->get(route('dashboard'))->assertDontSee('data-tooltip="Reportes"', false);
        $this->get(route('reportes.index'))->assertForbidden();
        $this->get(route('reportes.generar', 'privado'))->assertForbidden();

        $usuario->givePermissionTo('reportes.ver');
        $this->iniciarSesion($usuario->fresh())->get(route('reportes.index'))->assertOk()
            ->assertSee('data-tooltip="Reportes"', false)
            ->assertSee('No hay reportes disponibles')->assertDontSee('Generar vista previa');
        $this->get(route('reportes.generar', 'desconocido'))->assertNotFound();
    }

    public function test_la_busqueda_combina_categoria_y_texto_sin_exponer_reportes_restringidos(): void
    {
        $this->registrarCatalogo();
        $usuario = User::factory()->conRol()->create();
        $this->iniciarSesion($usuario);
        Livewire::test(Index::class)
            ->assertSeeInOrder(['Reportes de inventario', '1 reporte', 'Listado técnico', 'Reportes por departamento', '1 reporte', 'Listado regional'])
            ->assertDontSee('Reportes administrativos')
            ->assertSee('Listado técnico')->assertSee('Listado regional')->assertDontSee('Listado reservado')
            ->set('buscar', 'TECNICO')->assertSee('Listado técnico')->assertDontSee('Listado regional')
            ->assertDontSee('Reportes por departamento')
            ->set('categoria', 'departamentos')->assertSee('No se encontraron reportes.')
            ->set('buscar', 'dependencia')->assertSee('Listado regional')
            ->assertDontSee('Reportes por departamento')
            ->call('limpiar')->assertSee('Listado técnico')
            ->set('buscar', 'territorial')->assertSee('Listado regional')->assertDontSee('Listado técnico')
            ->set('buscar', 'inventario')->assertSee('Listado técnico')->assertDontSee('Listado regional');

        $this->get(route('reportes.generar', 'reservado'))->assertNotFound();
        $this->iniciarSesion(User::factory()->conRol(User::ROL_ADMINISTRADOR)->create())
            ->get(route('reportes.index'))->assertOk()->assertSee('Listado reservado');
    }

    public function test_se_exige_el_permiso_de_origen_al_consultar_y_al_abrir_el_enlace(): void
    {
        $this->registrarCatalogo();
        $usuario = User::factory()->conRol()->create();
        $this->iniciarSesion($usuario);
        $vista = Livewire::test(Generar::class, ['tipo' => 'tecnico'])->assertOk();
        Role::findByName(User::ROL_TECNICO)->revokePermissionTo('catalogos.departamentos.ver');
        $this->iniciarSesion($usuario->fresh());
        $vista->call('consultar')->assertNotFound();
        $this->get(route('reportes.generar', 'tecnico'))->assertNotFound();
        $this->get(route('reportes.index'))->assertDontSee('Listado técnico');
    }

    public function test_la_vista_previa_valida_fechas_y_opciones_y_consulta_solo_los_datos_filtrados(): void
    {
        $this->travelTo(now()->setDate(2024, 3, 31));
        $this->registrarCatalogo();
        $usuario = User::factory()->conRol()->create();
        $primero = Departamento::factory()->create(['nombre' => 'Compras', 'creado_por' => $usuario->id]);
        Departamento::factory()->create(['nombre' => 'Archivo', 'creado_por' => $usuario->id]);

        $this->iniciarSesion($usuario)->get(route('reportes.generar', 'tecnico'))->assertOk();
        Livewire::test(Generar::class, ['tipo' => 'tecnico'])
            ->set('filtros', ['ajeno' => '1'])->call('consultar')->assertHasErrors('filtros')
            ->call('limpiar')->set('filtros.departamento', '99999')->call('consultar')
            ->assertHasErrors('filtros.departamento')->assertSee('Seleccione una opción válida.')
            ->set('filtros.departamento', (string) $primero->id)
            ->set('desde', '2026-03-04')->set('hasta', '2026-03-01')->call('consultar')
            ->assertHasErrors('hasta')->assertSee('La fecha final debe ser igual o posterior a la fecha inicial.')
            ->assertDispatched('toast', type: 'warning', message: 'La fecha final debe ser igual o posterior a la fecha inicial.')
            ->call('elegirPeriodo', 'anterior')->assertSet('desde', '2024-02-01')->assertSet('hasta', '2024-02-29')
            ->call('elegirPeriodo', 'todo')->assertSet('desde', '')->assertSet('hasta', '')
            ->call('consultar')->assertHasNoErrors()
            ->assertDispatched('toast', type: 'success', title: 'Vista previa generada', message: 'Listado técnico · 1 registro')
            ->assertSee('Compras')->assertDontSee('Archivo')->assertSee('1 registro')
            ->call('setPage', 1)->assertNotDispatched('toast')
            ->call('modificar')->call('limpiar')->call('consultar')->assertSee('2 registros')->assertSee('Archivo');
    }

    private function iniciarSesion(User $usuario): static
    {
        return $this->actingAs($usuario)->withSession(['auth_window' => [
            'user_id' => $usuario->id,
            'expires_at' => now()->addHour()->timestamp,
            'password' => hash('sha256', $usuario->getAuthPassword()),
        ]]);
    }

    private function registrarCatalogo(): void
    {
        $this->app->instance(CatalogoReportes::class, new CatalogoReportes([
            new ReporteDePrueba('tecnico', 'Listado técnico', 'Consulta general', 'inventario', 'box', ['catalogos.departamentos.ver'], ['nombre' => 'Nombre'], historico: true),
            new ReporteDePrueba('regional', 'Listado regional', 'Consulta territorial', 'departamentos', 'building', ['catalogos.departamentos.ver'], ['nombre' => 'Nombre'], ['dependencia']),
            new ReporteDePrueba('reservado', 'Listado reservado', 'Consulta interna', 'administrativos', 'shield', ['usuarios.ver'], ['nombre' => 'Nombre']),
        ]));
    }
}

final readonly class ReporteDePrueba extends Reporte
{
    public function filtros(array $seleccion): array
    {
        return ['departamento' => ['etiqueta' => 'Departamento', 'opciones' => Departamento::query()->pluck('nombre', 'id')->all()]];
    }

    public function vistaPrevia(array $filtros): LengthAwarePaginator
    {
        $consulta = Departamento::query()->orderBy('id');
        if (isset($filtros['departamento'])) {
            $consulta->whereKey($filtros['departamento']);
        }

        return $consulta->paginate(10)->through(fn (Departamento $departamento): array => ['nombre' => $departamento->nombre]);
    }
}
