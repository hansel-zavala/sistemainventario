<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Departamento;
use App\Models\Herramienta;
use App\Models\Insumo;
use App\Models\Prestamo;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class IntegracionDashboardTest extends TestCase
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
        $usuario = User::factory()->conRol()->create();
        $this->withoutVite()->actingAs($usuario)->withSession(['auth_window' => [
            'user_id' => $usuario->id, 'expires_at' => now()->addHour()->timestamp,
            'password' => hash('sha256', $usuario->getAuthPassword()),
        ]]);

        return $usuario;
    }

    public function test_se_comparten_minimos_sin_limitar_el_total_y_se_actualizan_al_volver(): void
    {
        $this->iniciarSesion();
        $insumo = Insumo::factory()->create(['nombre' => 'Cable', 'cantidad_actual' => 0, 'stock_minimo' => 1]);
        Insumo::factory()->count(7)->create(['cantidad_actual' => 1, 'stock_minimo' => 2,
            'categoria_id' => $insumo->categoria_id, 'unidad_medida_id' => $insumo->unidad_medida_id]);
        DB::enableQueryLog();
        $panel = $this->get(route('dashboard'))->assertOk()->assertSeeText('Última actualización')
            ->assertSeeText('Cargando gráficos históricos')->assertSeeText('Cargando operaciones');
        $consultas = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(1, array_filter($consultas, fn (array $consulta): bool => str_contains($consulta['query'], 'insumos') && str_contains($consulta['query'], 'stock_minimo')));
        $this->assertCount(6, $panel->viewData('alertas'));
        $this->assertSame(['total' => 8, 'agotadas' => 1], $panel->viewData('datos')['bajas']);
        $insumo->update(['cantidad_actual' => 5]);
        config(['dashboard.widgets.alertas.visible' => false]);
        $datos = $this->get(route('dashboard'))->assertOk()->viewData('datos');
        $this->assertSame(['total' => 7, 'agotadas' => 0], $datos['bajas']);
    }

    public function test_la_vista_respeta_el_orden_global_y_agrupa_los_graficos_visibles(): void
    {
        $this->iniciarSesion();
        config([
            'dashboard.widgets.alertas.orden' => 1,
            'dashboard.widgets.seguimiento.visible' => false,
            'dashboard.widgets.taller.orden' => 2,
        ]);

        $this->get(route('dashboard'))->assertOk()
            ->assertSeeTextInOrder(['Requiere atención', 'Actividad del sistema', 'Estado de taller', 'Resumen del inventario'])
            ->assertDontSeeText('Seguimiento operativo')
            ->assertSeeText('Última actualización');
    }

    public function test_un_fallo_en_existencias_no_se_presenta_como_un_inventario_sin_alertas(): void
    {
        $this->iniciarSesion();
        Exceptions::fake();
        DB::connection()->beforeExecuting(static function (string $sql): void {
            if (str_contains($sql, 'insumos') && str_contains($sql, 'stock_minimo')) {
                throw new QueryException('sqlite', $sql, [], new RuntimeException('Error interno de existencias'));
            }
        });

        $panel = $this->get(route('dashboard'))->assertOk()->assertSeeText('Información no disponible')
            ->assertSeeText('Reintentar')->assertDontSeeText('Todo está al día.')->assertDontSee('Error interno de existencias');
        $this->assertNull($panel->viewData('alertas'));
        $this->assertNull($panel->viewData('datos')['bajas']);
        $this->assertSame(0, $panel->viewData('datos')['equipos']['total']);
        Exceptions::assertReported(QueryException::class);
    }

    public function test_reportes_de_inventario_aplican_filtros_y_revalidan_permisos(): void
    {
        $usuario = $this->iniciarSesion();
        Insumo::factory()->create(['nombre' => 'Cable bajo', 'cantidad_actual' => 1, 'stock_minimo' => 2]);
        Insumo::factory()->create(['nombre' => 'Papel normal', 'cantidad_actual' => 9, 'stock_minimo' => 1]);
        Insumo::factory()->create(['nombre' => 'Insumo inactivo', 'activo' => false]);
        $bajas = route('reportes.generar', ['tipo' => 'inventario.existencias-bajas', 'panel' => 'bajas']);
        $activos = route('reportes.generar', ['tipo' => 'inventario.insumos', 'panel' => 'activos']);
        $this->get(route('dashboard'))->assertOk()->assertSee($bajas)->assertSee($activos);
        $this->get($bajas)->assertOk()->assertSeeText('Cable bajo')->assertDontSeeText('Papel normal');
        $this->get($activos)->assertOk()->assertSeeText('Papel normal')->assertDontSeeText('Insumo inactivo');
        $this->get(route('reportes.generar', ['tipo' => 'inventario.insumos', 'panel' => 'parciales']))->assertUnprocessable();
        Role::findByName(User::ROL_TECNICO)->revokePermissionTo('reportes.inventario');
        $this->actingAs($usuario->fresh())->get(route('dashboard'))->assertOk()->assertDontSee($bajas)->assertDontSee($activos);
        $this->get($bajas)->assertNotFound();
    }

    public function test_el_reporte_parcial_muestra_solo_prestamos_activos_con_alguna_devolucion(): void
    {
        $usuario = $this->iniciarSesion();
        $destino = Departamento::factory()->create();
        foreach (['Parcial', 'Sin devolución', 'Finalizado'] as $nombre) {
            $prestamo = Prestamo::create(['departamento_destino_id' => $destino->id, 'fecha_prestamo' => now(),
                'fecha_prevista_devolucion' => now()->addDay(), 'registrado_por' => $usuario->id,
                'persona_recibe' => $nombre, 'estado' => $nombre === 'Finalizado' ? 'completado' : 'activo']);
            $prestamo->detalles()->create(['herramienta_id' => Herramienta::factory()->create()->id,
                'cantidad_prestada' => 2, 'cantidad_devuelta' => match ($nombre) {
                    'Parcial' => 1, 'Finalizado' => 2, default => 0,
                }, 'estado' => $nombre === 'Finalizado' ? 'devuelto' : 'prestado']);
        }

        $url = route('reportes.generar', ['tipo' => 'movimientos.prestamos', 'panel' => 'parciales']);
        $this->get(route('dashboard'))->assertOk()->assertSee($url);
        $this->get($url)->assertOk()->assertSeeText('Parcial')->assertDontSeeText('Sin devolución')->assertDontSeeText('Finalizado');
    }
}
