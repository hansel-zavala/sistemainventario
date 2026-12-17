<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Dashboard\Recientes;
use App\Models\Auditoria;
use App\Models\IngresoTaller;
use App\Models\Insumo;
use App\Models\MovimientoInventario;
use App\Models\Tinta;
use App\Models\UnidadMedida;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SeguimientoDashboardTest extends TestCase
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

    private function iniciarSesion(string $rol = User::ROL_TECNICO): User
    {
        $usuario = User::factory()->conRol($rol)->create();
        $this->withoutVite()->actingAs($usuario)->withSession(['auth_window' => [
            'user_id' => $usuario->id, 'expires_at' => now()->addHour()->timestamp,
            'password' => hash('sha256', $usuario->getAuthPassword()),
        ]]);

        return $usuario;
    }

    public function test_los_accesos_abren_los_formularios_existentes(): void
    {
        $this->iniciarSesion();
        $panel = $this->get(route('dashboard'))->assertOk()->assertSeeText('Más acciones');
        $diagnosticos = route('taller.diagnostico.index', ['estado' => 'sin_diagnostico']);
        $panel->assertSee($diagnosticos);
        $this->get($diagnosticos)->assertOk()->assertSeeText('Sin diagnóstico');
        foreach (['movimientos.entradas' => 'guardarEntrada', 'movimientos.salidas' => 'guardarSalida',
            'movimientos.prestamos' => 'guardarPrestamo', 'inventario.tintas.recargas' => 'guardarRecarga',
            'inventario.equipos' => 'guardarEquipo', 'taller.servicio.index' => 'guardar'] as $ruta => $metodo) {
            $url = route($ruta, ['accion' => 'crear']);
            $panel->assertSee($url);
            $formulario = $this->get($url)->assertOk();
            if (str_starts_with($ruta, 'movimientos.')) {
                $formulario->assertSeeHtml('x-on:submit.prevent="$dispatch(\'confirm-action\'')
                    ->assertSeeHtml('run: () => $wire.'.$metodo.'()');
            } else {
                $formulario->assertSeeHtml('wire:submit="'.$metodo.'"');
            }
        }
    }

    public function test_el_enlace_conocido_no_permite_abrir_un_formulario_revocado(): void
    {
        $usuario = $this->iniciarSesion();
        Role::findByName(User::ROL_TECNICO)->syncPermissions(['dashboard.ver', 'movimientos.entradas.ver']);
        $url = route('movimientos.entradas', ['accion' => 'crear']);
        $this->actingAs($usuario->fresh())->get(route('dashboard'))->assertOk()->assertDontSee($url)->assertDontSeeText('Resumen administrativo');
        $this->get($url)->assertForbidden();
        $usuario->givePermissionTo('movimientos.entradas.registrar');
        $this->actingAs($usuario->fresh())->get(route('dashboard'))->assertOk()->assertSee($url);
    }

    public function test_las_alertas_separan_agotados_minimos_atencion_y_firmas(): void
    {
        $this->iniciarSesion();
        $this->get(route('dashboard'))->assertOk()->assertSeeText('Todo está al día.');
        Insumo::factory()->create(['nombre' => 'Cable agotado', 'cantidad_actual' => 0, 'stock_minimo' => 3]);
        Tinta::factory()->create(['nombre' => 'Cian bajo', 'botellas_completas' => 0, 'porcentaje_botella_abierta' => 25]);
        IngresoTaller::factory()->emitido()->create();

        $alertas = $this->get(route('dashboard'))->assertOk()->assertSeeText('0.25 botellas equivalentes')
            ->assertSeeText('Firma pendiente')->assertDontSeeText('Todo está al día.')->viewData('alertas');
        $this->assertSame(['Cable agotado', 'Cian bajo · Negro', 'Atención técnica', 'Firma pendiente'], array_column($alertas, 1));
    }

    public function test_las_alertas_respetan_la_unidad_y_el_saldo_equivalente_al_alcanzar_el_minimo(): void
    {
        $this->iniciarSesion();
        $unidad = UnidadMedida::factory()->create(['nombre_singular' => 'metro', 'nombre_plural' => 'metros', 'permite_decimales' => true]);
        foreach ([1, 1.5] as $saldo) {
            Insumo::factory()->create(['unidad_medida_id' => $unidad->id, 'cantidad_actual' => $saldo, 'stock_minimo' => $saldo]);
        }
        Tinta::factory()->create(['botellas_completas' => 1, 'porcentaje_botella_abierta' => 0, 'stock_minimo_botellas' => 1]);

        $this->get(route('dashboard'))->assertOk()
            ->assertSeeText('1 metro · mínimo 1')
            ->assertSeeText('1.5 metros · mínimo 1.5')
            ->assertSeeText('1 botella equivalente · mínimo 1');
    }

    public function test_actividad_agrupa_detalles_filtra_taller_y_revalida_el_acceso(): void
    {
        $usuario = $this->iniciarSesion();
        $insumo = Insumo::factory()->create(['nombre' => 'Cable de red']);
        foreach (range(1, 6) as $numero) {
            $entrada = MovimientoInventario::create(['tipo' => 'entrada', 'fecha_movimiento' => now()->subMinutes($numero), 'registrado_por' => $usuario->id]);
            foreach (range(1, 2) as $linea) {
                $detalle = $entrada->detalles()->create(['tipo_item' => 'insumo', 'item_id' => $insumo->id,
                    'cantidad' => 1, 'existencia_anterior' => 0, 'existencia_posterior' => 1]);
            }
        }
        $ingreso = IngresoTaller::factory()->emitido()->create();
        Auditoria::create(['modelo' => IngresoTaller::class, 'registro_id' => $ingreso->id, 'usuario_id' => $usuario->id,
            'accion' => 'creacion', 'valores_nuevos' => ['dato' => 'contenido privado']]);

        Livewire::test(Recientes::class)->assertViewHas('eventos', fn (array $filas): bool => count($filas) === 5)
            ->assertSee('2 artículos')->assertDontSee('contenido privado')->set('ampliado', true)
            ->assertViewHas('eventos', fn (array $filas): bool => count($filas) === 7)
            ->set('filtro', 'taller')->assertSee($ingreso->folio)->assertDontSee('2 artículos')
            ->set('filtro', 'movimientos')->assertDontSee($ingreso->folio)->assertSee('2 artículos')
            ->set('filtro', 'ajeno')->assertStatus(422);

        $url = route('historial.movimientos', ['fuente' => 'inventario', 'evento' => $detalle->id]);
        $this->get($url)->assertOk()->assertSeeHtml('detalle-movimiento-responsable');
        Role::findByName(User::ROL_TECNICO)->syncPermissions(['dashboard.ver', 'historial.movimientos.ver']);
        $this->actingAs($usuario->fresh())->get($url)->assertForbidden();
        Livewire::test(Recientes::class)->assertSee('No hay actividad reciente');
    }

    public function test_el_resumen_administrativo_respeta_el_alcance_de_usuarios_y_auditoria(): void
    {
        User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create();
        $admin = $this->iniciarSesion(User::ROL_ADMINISTRADOR);
        User::factory()->create(['activo' => false]);
        $resumen = $this->get(route('dashboard'))->assertOk()->assertSeeText('Resumen administrativo')->viewData('administracion');
        $this->assertSame(['activos' => 1, 'inactivos' => 1, 'auditoria' => 0], $resumen);
        foreach ([today()->subSecond(), today(), today()->endOfDay(), today()->addDay()] as $fecha) {
            $evento = new Auditoria(['modelo' => User::class, 'registro_id' => $admin->id, 'usuario_id' => $admin->id, 'accion' => 'creacion']);
            $evento->created_at = $fecha;
            $evento->save();
        }
        $this->get(route('dashboard'))->assertOk()->assertViewHas('administracion', ['activos' => 1, 'inactivos' => 1, 'auditoria' => 2]);

        Role::findByName(User::ROL_ADMINISTRADOR)->syncPermissions(['dashboard.ver', 'usuarios.ver']);
        $this->actingAs($admin->fresh())->get(route('dashboard'))->assertOk()
            ->assertViewHas('administracion', ['activos' => 1, 'inactivos' => 1])->assertDontSeeText('Eventos de administración');
    }
}
