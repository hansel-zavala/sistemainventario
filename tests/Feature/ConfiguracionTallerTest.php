<?php

namespace Tests\Feature;

use App\Livewire\Administracion\Configuracion\Taller;
use App\Models\DiagnosticoTaller;
use App\Models\PaseSalida;
use App\Models\ServicioTaller;
use App\Models\User;
use App\Services\Compartido\EncabezadoExportacion;
use App\Services\Taller\ConfiguracionTaller;
use App\Services\Taller\EncabezadosEmitidos;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ConfiguracionTallerTest extends TestCase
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

    public function test_workshop_editor_requires_its_own_permission(): void
    {
        $usuario = User::factory()->conRol()->create(['activo' => true]);
        $this->login($usuario);
        $ruta = route('administracion.configuracion.taller');

        $this->get($ruta)->assertForbidden();
        Livewire::test(Taller::class)->assertForbidden();

        $rol = Role::findByName(User::ROL_TECNICO);
        $rol->givePermissionTo(ConfiguracionTaller::PERMISO);
        $this->actingAs($usuario->fresh());
        $this->get($ruta)->assertOk()->assertSeeLivewire(Taller::class)
            ->assertSee('Nombre del jefe del departamento')
            ->assertDontSee('Encabezado de exportación');
        $this->get(route('administracion.configuracion.encabezado-exportacion'))->assertForbidden();

        $editor = Livewire::test(Taller::class)->set('texto', 'Taller');
        $numeracion = Livewire::test(Taller::class)->set('consecutivos.servicio', '500');
        $rol->revokePermissionTo(ConfiguracionTaller::PERMISO);
        $this->actingAs($usuario->fresh());
        $editor->call('guardar')->assertForbidden();
        $numeracion->call('guardarConsecutivos')->assertForbidden();
        $this->assertDatabaseEmpty(ConfiguracionTaller::TABLA);
    }

    public function test_workshop_editor_inherits_then_saves_an_independent_header_and_department_head(): void
    {
        $usuario = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]);
        $this->login($usuario);
        $general = app(EncabezadoExportacion::class);
        $general->guardar(['Encabezado general'], UploadedFile::fake()->image('general.png', 80, 100));
        $encabezadoGeneral = $general->leer();
        $editor = Livewire::test(Taller::class)
            ->assertSet('texto', 'Encabezado general')
            ->assertSee(EncabezadoExportacion::imagen($encabezadoGeneral), false)
            ->set('texto', "Taller de Informática\nSoporte técnico")
            ->set('nombreJefe', '  María López  ')
            ->call('guardar')->assertHasNoErrors();

        $this->assertSame($encabezadoGeneral, $general->leer());
        $general->guardar(['Encabezado general actualizado'], UploadedFile::fake()->image('nuevo.png', 40, 40));

        Livewire::test(Taller::class)
            ->assertSet('texto', "Taller de Informática\nSoporte técnico")
            ->assertSet('nombreJefe', 'María López')
            ->assertSee(EncabezadoExportacion::imagen($encabezadoGeneral), false);

        $logo = UploadedFile::fake()->image('taller.png', 60, 40);
        $editor->set('logo', $logo)->call('guardar')->assertHasNoErrors()->assertSet('logo', null);
        $editor->set('texto', 'Taller actualizado')->call('guardar')->assertHasNoErrors();

        $this->assertDatabaseHas(ConfiguracionTaller::TABLA, [
            'id' => 1,
            'nombre_jefe' => 'María López',
            'logo' => base64_encode($logo->get()),
        ]);
        $this->assertDatabaseCount(ConfiguracionTaller::TABLA, 1);
        $this->assertSame(['Encabezado general actualizado'], $general->leer()['lineas']);
    }

    public function test_workshop_editor_rejects_invalid_header_inputs_before_saving(): void
    {
        $usuario = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]);
        $this->login($usuario);

        Livewire::test(Taller::class)
            ->set('texto', '')
            ->call('guardar')->assertHasErrors('lineas')
            ->set('texto', 'Taller')
            ->set('nombreJefe', "Nombre\nApellido")
            ->call('guardar')->assertHasErrors(['nombreJefe' => 'not_regex'])
            ->set('nombreJefe', 'María López')
            ->set('logo', UploadedFile::fake()->createWithContent('escudo.png', 'No es una imagen'))
            ->call('guardar')->assertHasErrors('logo');

        $this->assertDatabaseEmpty(ConfiguracionTaller::TABLA);
    }

    public function test_workshop_editor_previews_validates_and_clears_the_signer_title(): void
    {
        $this->login(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]));
        $editor = Livewire::test(Taller::class)
            ->assertSet('cargoFirmante', '')
            ->set('cargoFirmante', str_repeat('A', 151))->call('guardar')->assertHasErrors(['cargoFirmante' => 'max'])
            ->set('cargoFirmante', "Coordinación\nTécnica")->call('guardar')->assertHasErrors(['cargoFirmante' => 'not_regex'])
            ->set('cargoFirmante', '  Coordinación de Soporte  ')
            ->assertSeeHtml('<p class="text-muted">Coordinación de Soporte</p>')
            ->call('guardar')->assertHasNoErrors()->assertSet('cargoFirmante', 'Coordinación de Soporte');

        Livewire::test(Taller::class)->assertSet('cargoFirmante', 'Coordinación de Soporte');
        $editor->set('cargoFirmante', '')->call('guardar')->assertHasNoErrors();
        $this->assertDatabaseHas(ConfiguracionTaller::TABLA, ['id' => 1, 'cargo_firmante' => null]);
    }

    public function test_workshop_reprints_keep_the_signer_title_from_each_issued_version(): void
    {
        $this->login(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]));
        $configuracion = app(ConfiguracionTaller::class);
        $encabezados = app(EncabezadosEmitidos::class);
        $lineas = ['Encabezado del taller'];
        $nombre = 'María López';
        $configuracion->guardar($lineas, null, $nombre);
        $sinCargo = $this->documentosConEncabezado($encabezados->fijar());
        $configuracion->guardar($lineas, null, $nombre, 'Coordinación de Soporte');
        $conCargo = $this->documentosConEncabezado($encabezados->fijar());
        $configuracion->guardar($lineas, null, $nombre, 'Dirección de Tecnología');

        $cargosPrevios = [
            'taller.servicio.imprimir' => 'Firma del jefe de Informática',
            'taller.diagnostico.imprimir' => 'Jefatura del Departamento de Informática',
            'taller.salidas.imprimir' => 'Jefatura de Informática',
        ];
        foreach ($cargosPrevios as $ruta => $cargoPrevio) {
            $this->get(route($ruta, $sinCargo[$ruta]))->assertOk()->assertSee($nombre)->assertSee($cargoPrevio)
                ->assertDontSee('Coordinación de Soporte')->assertDontSee('Dirección de Tecnología');
            $this->get(route($ruta, $conCargo[$ruta]))->assertOk()->assertSee($nombre)->assertSee('Coordinación de Soporte')
                ->assertDontSee($cargoPrevio)->assertDontSee('Dirección de Tecnología');
        }
        $this->assertDatabaseCount(EncabezadosEmitidos::TABLA, 2);
    }

    /** @return array<string, int> */
    private function documentosConEncabezado(string $encabezadoId): array
    {
        $atributos = ['encabezado_emitido_id' => $encabezadoId];
        $servicio = ServicioTaller::factory()->create($atributos);
        DiagnosticoTaller::factory()->create($atributos + ['servicio_id' => $servicio->id]);
        $pase = PaseSalida::factory()->create($atributos + ['servicio_id' => $servicio->id]);

        return [
            'taller.servicio.imprimir' => $servicio->id,
            'taller.diagnostico.imprimir' => $servicio->id,
            'taller.salidas.imprimir' => $pase->id,
        ];
    }

    public function test_workshop_editor_rejects_a_number_already_reached_and_keeps_other_series(): void
    {
        $this->login(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]));
        ServicioTaller::factory()->create(['id' => 70]);

        $editor = Livewire::test(Taller::class)
            ->assertSee('Próximo folio 000071')
            ->set('consecutivos.ingreso', '120')->set('consecutivos.servicio', '000070')
            ->call('guardarConsecutivos')->assertHasErrors('consecutivos.servicio');
        $this->assertDatabaseHas('taller_consecutivos', ['serie' => 'ingreso', 'siguiente_numero' => 1]);

        $editor->set('consecutivos.servicio', '000071')->call('guardarConsecutivos')->assertHasNoErrors();
        $this->assertDatabaseHas('taller_consecutivos', ['serie' => 'ingreso', 'siguiente_numero' => 120]);
        $this->assertDatabaseHas('taller_consecutivos', ['serie' => 'servicio', 'siguiente_numero' => 71]);
        $this->assertDatabaseHas('taller_consecutivos', ['serie' => 'pase_salida', 'siguiente_numero' => 1]);
    }

    private function login(User $usuario): void
    {
        $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));
    }
}
