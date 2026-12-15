<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Dashboard\Actividad;
use App\Models\Departamento;
use App\Models\Equipo;
use App\Models\Herramienta;
use App\Models\IngresoTaller;
use App\Models\Insumo;
use App\Models\MovimientoInventario;
use App\Models\Prestamo;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ActividadDashboardTest extends TestCase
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

    private function iniciarSesion(): User
    {
        $this->travelTo(Carbon::parse('2026-03-04 14:00:00'));
        $usuario = User::factory()->conRol()->create();
        $this->withoutVite()->actingAs($usuario)->withSession(['auth_window' => [
            'user_id' => $usuario->id, 'expires_at' => now()->addHour()->timestamp,
            'password' => hash('sha256', $usuario->getAuthPassword()),
        ]]);

        return $usuario;
    }

    public function test_cuenta_operaciones_por_fecha_y_completa_los_intervalos_sin_actividad(): void
    {
        $usuario = $this->iniciarSesion();
        $insumo = Insumo::factory()->create(['nombre' => 'Cable UTP']);
        $herramienta = Herramienta::factory()->create();
        foreach ([
            ['entrada', '2025-09-30 23:59:59'], ['entrada', '2025-10-01 00:00:00'],
            ['apertura', '2026-03-02 10:00:00'], ['salida', '2026-03-02 12:00:00'],
            ['entrada', '2026-03-04 09:15:00'], ['entrada', '2026-03-05 00:00:00'],
        ] as [$tipo, $fecha]) {
            $movimiento = MovimientoInventario::create(['tipo' => $tipo, 'fecha_movimiento' => $fecha, 'registrado_por' => $usuario->id]);
            foreach (['insumo' => $insumo, 'herramienta' => $herramienta] as $articulo => $item) {
                $movimiento->detalles()->create(['tipo_item' => $articulo, 'item_id' => $item->id,
                    'cantidad' => 5, 'existencia_anterior' => 0, 'existencia_posterior' => 5]);
            }
        }

        $url = route('reportes.generar', ['tipo' => 'movimientos.entradas', 'desde' => '2026-03-02', 'hasta' => '2026-03-04']);
        Livewire::test(Actividad::class)->assertSet('periodo', 'ultimos_seis_meses')
            ->assertSee('Barras')->assertSee('Líneas')
            ->assertViewHas('series', fn (array $series): bool => $series['movimientos']['entrada'] === [1, 0, 0, 0, 0, 1])
            ->set('periodo', 'ultimos_tres_meses')->assertViewHas('desde', '2026-01-01')
            ->set('periodo', 'anio')->assertViewHas('series', fn (array $series): bool => $series['movimientos']['salida'] === [0, 0, 1])
            ->set('periodo', 'mes')->assertViewHas('series', fn (array $series): bool => $series['movimientos']['salida'] === [0, 1, 0, 0])
            ->set('periodo', 'semana')->assertSee($url)
            ->assertViewHas('series', fn (array $series): bool => $series['movimientos'] === ['entrada' => [0, 0, 1], 'salida' => [1, 0, 0]]);

        $this->get($url)->assertOk()->assertSeeText('Cable UTP')->assertSeeText('2 registros');
    }

    public function test_agrupa_articulos_de_una_entrega_y_conserva_devoluciones_parciales_e_historicas(): void
    {
        $usuario = $this->iniciarSesion();
        $prestamo = Prestamo::create(['departamento_destino_id' => Departamento::factory()->create()->id,
            'fecha_prestamo' => '2026-02-28', 'fecha_prevista_devolucion' => '2026-03-14',
            'persona_recibe' => 'Ana', 'registrado_por' => $usuario->id, 'estado' => 'activo']);
        foreach ([1, 2] as $numero) {
            $detalle = $prestamo->detalles()->create(['herramienta_id' => Herramienta::factory()->create()->id,
                'cantidad_prestada' => 4, 'cantidad_devuelta' => 2, 'estado' => 'prestado']);
            $detalle->devoluciones()->create(['cantidad' => 1, 'fecha_devolucion' => '2026-03-03 10:00:00', 'recibido_por' => $usuario->id]);
        }
        $detalle->devoluciones()->create(['cantidad' => 1, 'fecha_devolucion' => '2026-03-03 11:00:00', 'recibido_por' => $usuario->id]);
        $prestamo->detalles()->create(['herramienta_id' => Herramienta::factory()->create()->id,
            'cantidad_prestada' => 1, 'cantidad_devuelta' => 1, 'estado' => 'devuelto',
            'fecha_devolucion' => '2026-03-04 08:00:00', 'recibido_por' => $usuario->id]);

        Livewire::test(Actividad::class)
            ->assertViewHas('series', fn (array $series): bool => $series['prestamos']['prestamo'] === [0, 0, 0, 0, 1, 0])
            ->set('periodo', 'semana')
            ->assertViewHas('series', fn (array $series): bool => $series['prestamos'] === ['prestamo' => [0, 0, 0], 'devolucion' => [0, 2, 1]]);
    }

    public function test_sin_permisos_de_historial_no_se_envian_series_ni_enlaces_restringidos(): void
    {
        $usuario = $this->iniciarSesion();
        $rol = Role::findByName(User::ROL_TECNICO);
        $rol->syncPermissions(['dashboard.ver', 'movimientos.entradas.ver', 'movimientos.salidas.ver', 'movimientos.prestamos.ver']);
        Livewire::actingAs($usuario->fresh())->test(Actividad::class)
            ->assertSee('Sin movimientos registrados')->assertDontSee('Ver reporte detallado')
            ->assertViewHas('series', fn (array $series): bool => array_keys($series) === ['movimientos'])
            ->set('periodo', 'inventado')->assertStatus(422);

        $rol->revokePermissionTo('movimientos.salidas.ver');
        Livewire::actingAs($usuario->fresh())->test(Actividad::class)->assertForbidden();
    }

    public function test_el_periodo_cruza_el_anio_sin_consultar_indicadores_actuales(): void
    {
        $this->iniciarSesion();
        $this->travelTo(Carbon::parse('2026-01-01 09:00:00'));
        $actividad = Livewire::test(Actividad::class)->assertViewHas('desde', '2025-08-01');

        DB::enableQueryLog();
        $actividad->set('periodo', 'semana')
            ->assertViewHas('desde', '2025-12-29')->assertViewHas('hasta', '2026-01-01')
            ->assertViewHas('series', fn (array $series): bool => $series['movimientos']['entrada'] === [0, 0, 0, 0]);
        $consultas = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $this->assertCount(2, array_filter($consultas, static fn (string $sql): bool => str_contains($sql, 'as periodo')));
        $this->assertDoesNotMatchRegularExpression('/\b(equipos|herramientas|insumos|tintas|ingresos_taller|auditorias)\b/i', implode("\n", $consultas));
    }

    public function test_un_fallo_en_una_serie_permite_reintentar_y_conserva_la_otra(): void
    {
        $this->iniciarSesion();
        Exceptions::fake();
        $fallar = true;
        DB::connection()->beforeExecuting(static function (string $sql) use (&$fallar): void {
            if ($fallar && str_contains($sql, 'movimientos_inventario')) {
                $fallar = false;
                throw new QueryException('sqlite', $sql, [], new RuntimeException('Detalle interno de la consulta'));
            }
        });

        Livewire::test(Actividad::class)
            ->assertSee('Información no disponible')->assertSee('Reintentar')->assertDontSee('Detalle interno de la consulta')
            ->assertViewHas('series', fn (array $series): bool => $series['movimientos'] === null && is_array($series['prestamos']))
            ->call('$refresh')->assertDontSee('Información no disponible')->assertSee('Sin movimientos registrados');
        Exceptions::assertReported(QueryException::class);
    }

    public function test_los_graficos_actuales_funcionan_sin_las_tarjetas_ni_los_graficos_historicos(): void
    {
        $usuario = $this->iniciarSesion();
        Role::findByName(User::ROL_TECNICO)->syncPermissions(['dashboard.ver', 'inventario.equipos.ver', 'taller.ingresos.ver']);
        config(['dashboard.widgets.inventario.visible' => false, 'dashboard.widgets.seguimiento.visible' => false]);
        Equipo::factory()->create();
        IngresoTaller::factory()->emitido()->create();

        $this->actingAs($usuario->fresh())->get(route('dashboard'))->assertOk()
            ->assertSeeText('Disponibilidad de equipos')->assertSeeText('Estado de taller')
            ->assertSeeText('100.0%')->assertDontSeeText('Período de los gráficos históricos')
            ->assertDontSeeText('Seguimiento operativo')->assertDontSeeText('Resumen del inventario');
    }
}
