<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\CentroNotificaciones;
use App\Models\Departamento;
use App\Models\Herramienta;
use App\Models\IngresoTaller;
use App\Models\Insumo;
use App\Models\PaseSalida;
use App\Models\Prestamo;
use App\Models\ServicioTaller;
use App\Models\Tinta;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AlertasAutomaticasTest extends TestCase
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

    public function test_stock_respeta_minimo_fracciones_y_lectura_hasta_una_nueva_incidencia(): void
    {
        $usuario = User::factory()->conRol()->create();
        $insumo = Insumo::factory()->create(['cantidad_actual' => 2, 'stock_minimo' => 2]);
        Herramienta::factory()->create(['cantidad_actual' => 0]);
        Insumo::factory()->create(['activo' => false, 'cantidad_actual' => 0]);
        Tinta::factory()->create(['botellas_completas' => 1, 'porcentaje_botella_abierta' => 1, 'stock_minimo_botellas' => 1]);
        Tinta::factory()->create(['botellas_completas' => 0, 'porcentaje_botella_abierta' => 50, 'stock_minimo_botellas' => 1]);

        $panel = Livewire::actingAs($usuario)->test(CentroNotificaciones::class)->call('abrir')
            ->assertSee('3 sin leer')->assertSee('Sin existencias')->assertSee('Saldo 0.5')
            ->assertSee($insumo->nombre)->assertSee(route('inventario.insumos'));
        $aviso = $usuario->notifications()->where('type', 'alerta:insumos')->sole();
        $panel->call('marcarLeida', $aviso->id);
        $insumo->update(['cantidad_actual' => 1]);
        $panel->call('abrir')->assertSee('2 sin leer')->assertSee('Saldo 1');
        $this->assertNotNull($aviso->refresh()->read_at);
        $this->assertSame(3, $usuario->notifications()->count());

        $insumo->update(['cantidad_actual' => 9]);
        $panel->call('abrir')->assertSee('Alerta resuelta');
        $insumo->update(['cantidad_actual' => 0]);
        $panel->call('abrir')->assertSee('3 sin leer');
        $this->assertSame(4, $usuario->notifications()->count());
    }

    public function test_solo_vencen_prestamos_activos_y_se_resuelven_sin_simular_lectura(): void
    {
        $this->freezeTime();
        $usuario = User::factory()->conRol()->create();
        $datos = ['departamento_destino_id' => Departamento::factory()->create()->id, 'persona_recibe' => 'Ana',
            'registrado_por' => $usuario->id, 'fecha_prestamo' => now()->subDays(2),
            'fecha_prevista_devolucion' => now()->subDay(), 'estado' => 'activo'];
        $prestamo = Prestamo::create($datos);
        Prestamo::create([...$datos, 'estado' => 'completado']);
        Prestamo::create([...$datos, 'fecha_prevista_devolucion' => now()->addDay()]);
        $this->artisan('alertas:generar')->assertSuccessful();
        $this->artisan('alertas:generar')->assertSuccessful();
        $aviso = $usuario->notifications()->sole();
        $panel = Livewire::actingAs($usuario)->test(CentroNotificaciones::class)->call('abrir')
            ->assertSee('1 sin leer')->assertSee("Préstamo #{$prestamo->id}")->assertSee('filtroEstado=vencido');
        $prestamo->update(['estado' => 'completado']);
        $panel->call('abrir')->assertSee('0 sin leer')->assertSee('Alerta resuelta')->call('marcarTodas');
        $this->assertNull($aviso->refresh()->read_at);
    }

    public function test_mantenimiento_requiere_ingreso_emitido_y_se_cierra_con_el_pase(): void
    {
        $usuario = User::factory()->conRol()->create();
        IngresoTaller::factory()->create(['motivo' => 'Mantenimiento']);
        IngresoTaller::factory()->emitido()->create(['motivo' => 'Diagnóstico']);
        $ingreso = IngresoTaller::factory()->emitido()->create();
        $panel = Livewire::actingAs($usuario)->test(CentroNotificaciones::class)->call('abrir')
            ->assertSee('1 sin leer')->assertSee('Mantenimiento pendiente')->assertSee('q='.$ingreso->folio);
        $servicio = ServicioTaller::factory()->create(['ingreso_id' => $ingreso->id]);
        PaseSalida::factory()->create(['servicio_id' => $servicio->id]);
        $panel->call('abrir')->assertSee('0 sin leer')->assertSee('Alerta resuelta')->assertDontSee('Ir al módulo');
    }

    public function test_el_proceso_respeta_cuentas_activas_y_permisos_incluso_si_se_revocan(): void
    {
        $usuario = User::factory()->conRol()->create();
        $otro = User::factory()->conRol(User::ROL_ADMINISTRADOR)->create();
        $inactivo = User::factory()->conRol()->create(['activo' => false]);
        $sinRol = User::factory()->create(['activo' => true]);
        $insumo = Insumo::factory()->create(['cantidad_actual' => 0]);
        $this->artisan('alertas:generar')->assertSuccessful();
        $this->assertSame(1, $usuario->notifications()->count());
        $this->assertSame(1, $otro->notifications()->count());
        $this->assertSame(0, $inactivo->notifications()->count());
        $this->assertSame(0, $sinRol->notifications()->count());

        Role::findByName(User::ROL_TECNICO)->revokePermissionTo('inventario.insumos.ver');
        Livewire::actingAs($usuario->fresh())->test(CentroNotificaciones::class)
            ->call('abrir')->assertSee('0 sin leer')->assertDontSee($insumo->nombre)->call('marcarTodas');
        $this->assertNull($usuario->notifications()->sole()->read_at);
    }
}
