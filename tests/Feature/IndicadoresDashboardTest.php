<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Departamento;
use App\Models\Equipo;
use App\Models\Herramienta;
use App\Models\IngresoTaller;
use App\Models\Insumo;
use App\Models\PaseSalida;
use App\Models\Prestamo;
use App\Models\ServicioTaller;
use App\Models\Tinta;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class IndicadoresDashboardTest extends TestCase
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
        $usuario = User::factory()->conRol()->create(['name' => 'María José López']);
        $this->withoutVite()->actingAs($usuario)->withSession(['auth_window' => [
            'user_id' => $usuario->id,
            'expires_at' => now()->addHour()->timestamp,
            'password' => hash('sha256', $usuario->getAuthPassword()),
        ]]);

        return $usuario;
    }

    #[TestWith([6, 'Buenos días'])]
    #[TestWith([12, 'Buenas tardes'])]
    #[TestWith([18, 'Buenas noches'])]
    #[TestWith([0, 'Buenas noches'])]
    public function test_encabezado_institucional_y_resumen_vacio(int $hora, string $saludo): void
    {
        $this->travelTo(Carbon::create(2026, 12, 14, $hora, 0, 0, 'America/Tegucigalpa'));
        $this->iniciarSesion();

        $datos = $this->get(route('dashboard'))->assertOk()
            ->assertSeeText($saludo.', María')->assertDontSeeText($saludo.', María José')
            ->assertSeeText('Lunes, 14 de diciembre de 2026')
            ->assertSeeText('Resumen del inventario')->assertSeeText('Seguimiento operativo')
            ->assertDontSeeText('Información no disponible')->viewData('datos');

        $this->assertCount(7, $datos);
        foreach ($datos as $indicador) {
            $this->assertSame(0, $indicador['total']);
        }
    }

    public function test_prestamos_y_reservas_por_registro_sin_duplicar_el_prestamo(): void
    {
        $usuario = $this->iniciarSesion();
        $herramienta = Herramienta::factory()->create(['cantidad_actual' => 10]);
        Herramienta::factory()->create(['tipo_control' => 'individual', 'cantidad_actual' => 1]);
        Equipo::factory()->create(['activo' => false]);
        Equipo::factory()->create();
        $base = ['departamento_destino_id' => Departamento::factory()->create()->id, 'registrado_por' => $usuario->id,
            'fecha_prestamo' => now()->subDays(3), 'fecha_prevista_devolucion' => now()->subDay(), 'persona_recibe' => 'Ana'];
        foreach (['activo', 'pendiente_firma'] as $estado) {
            $prestamo = Prestamo::create([...$base, 'estado' => $estado, 'persona_recibe' => $estado === 'activo' ? 'Entrega activa' : 'Reserva pendiente']);
            $prestamo->detalles()->create(['equipo_id' => Equipo::factory()->create()->id,
                'cantidad_prestada' => 1, 'cantidad_devuelta' => 0, 'estado' => 'prestado']);
            $prestamo->detalles()->create(['herramienta_id' => $herramienta->id,
                'cantidad_prestada' => 5, 'cantidad_devuelta' => $estado === 'activo' ? 2 : 0, 'estado' => 'prestado']);
        }

        $datos = $this->get(route('dashboard'))->assertOk()
            ->assertSeeText('1 disponible')->assertSeeText('1 vencido')
            ->assertSee(route('movimientos.prestamos', ['filtroEstado' => 'activo']))->viewData('datos');

        $this->assertSame(['total' => 3, 'disponibles' => 1, 'prestados' => 1, 'reservados' => 1], $datos['equipos']);
        $this->assertSame(['total' => 2, 'individuales' => 1, 'disponibles' => 2, 'prestadas' => 1], $datos['herramientas']);
        $this->assertSame(['total' => 1, 'parciales' => 1, 'vencidos' => 1], $datos['prestamos']);
        $this->get(route('movimientos.prestamos', ['filtroEstado' => 'activo']))->assertOk()
            ->assertSeeText('Entrega activa')->assertDontSeeText('Reserva pendiente');
    }

    public function test_minimos_incluyen_agotados_una_sola_vez_y_respetan_la_botella_abierta(): void
    {
        $this->iniciarSesion();
        Herramienta::factory()->create(['tipo_control' => 'individual', 'cantidad_actual' => 1, 'stock_minimo' => 1]);
        Herramienta::factory()->create(['cantidad_actual' => 2, 'stock_minimo' => 2]);
        Insumo::factory()->create(['cantidad_actual' => 0, 'stock_minimo' => 0]);
        Insumo::factory()->create(['cantidad_actual' => 15, 'stock_minimo' => 1]);
        Tinta::factory()->create(['botellas_completas' => 1, 'porcentaje_botella_abierta' => 30, 'stock_minimo_botellas' => 1.25]);
        Tinta::factory()->create(['botellas_completas' => 0, 'porcentaje_botella_abierta' => 15]);
        Tinta::factory()->create(['activo' => false, 'botellas_completas' => 0]);

        $datos = $this->get(route('dashboard'))->assertOk()->viewData('datos');

        $this->assertSame(['total' => 2, 'total_bajas' => 1, 'agotadas' => 1], $datos['insumos']);
        $this->assertSame(['total' => 2, 'total_bajas' => 1, 'agotadas' => 0], $datos['tintas']);
        $this->assertSame(['total' => 3, 'agotadas' => 1], $datos['bajas']);
    }

    public function test_taller_excluye_borradores_y_casos_con_pase_aunque_falte_la_firma(): void
    {
        $this->iniciarSesion();
        IngresoTaller::factory()->create(['numero_inventario' => 'BORRADOR-001']);
        $pendiente = IngresoTaller::factory()->emitido()->create(['firmado_en' => now()]);
        ServicioTaller::factory()->create(['ingreso_id' => IngresoTaller::factory()->emitido()->create()->id]);
        $servicio = ServicioTaller::factory()->create(['ingreso_id' => IngresoTaller::factory()->emitido()->create()->id]);
        PaseSalida::factory()->create(['servicio_id' => $servicio->id]);

        $url = route('taller.atencion.index', ['estadoAtencion' => 'emitidos_sin_pase']);
        $datos = $this->get(route('dashboard'))->assertOk()->assertSee($url)->viewData('datos');

        $this->assertSame(['total' => 2, 'finalizadas' => 1, 'sin_iniciar' => 1], $datos['taller']);
        $this->get($url)->assertOk()->assertSeeText($pendiente->folio)
            ->assertDontSeeText('BORRADOR-001')->assertDontSeeText($servicio->ingreso->folio);
    }

    public function test_un_tecnico_con_solo_insumos_no_recibe_otras_cifras_ni_enlace_a_reportes(): void
    {
        $usuario = $this->iniciarSesion();
        Role::findByName(User::ROL_TECNICO)->syncPermissions(['dashboard.ver', 'inventario.insumos.ver']);
        Tinta::factory()->create(['botellas_completas' => 0]);

        $this->actingAs($usuario->fresh());
        DB::enableQueryLog();
        $datos = $this->get(route('dashboard'))->assertOk()
            ->assertDontSeeText('Préstamos activos')->assertDontSeeText('Atenciones técnicas pendientes')
            ->assertDontSee(route('reportes.generar', 'inventario.existencias-bajas'))->viewData('datos');
        $consultas = implode("\n", array_column(DB::getQueryLog(), 'query'));
        DB::disableQueryLog();

        $this->assertStringContainsString('insumos', $consultas);
        $this->assertDoesNotMatchRegularExpression('/\b(equipos|herramientas|tintas|prestamos|ingresos_taller|auditorias|movimientos_inventario)\b/i', $consultas);
        $this->assertSame(['insumos', 'bajas'], array_keys($datos));
        $this->assertSame(0, $datos['bajas']['total']);
    }
}
