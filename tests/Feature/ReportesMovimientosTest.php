<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Reportes\Generar;
use App\Livewire\Reportes\Index;
use App\Models\Departamento;
use App\Models\Equipo;
use App\Models\Herramienta;
use App\Models\Insumo;
use App\Models\MovimientoInventario;
use App\Models\Prestamo;
use App\Models\RecargaTinta;
use App\Models\Tinta;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReportesMovimientosTest extends TestCase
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
        $this->actingAs($usuario)->withSession(['auth_window' => [
            'user_id' => $usuario->id,
            'expires_at' => now()->addHour()->timestamp,
            'password' => hash('sha256', $usuario->getAuthPassword()),
        ]]);

        return $usuario;
    }

    public function test_entradas_por_detalle_incluyen_el_dia_completo_y_exportan_el_mismo_periodo(): void
    {
        $usuario = $this->iniciarSesion();
        $insumo = Insumo::factory()->create(['nombre' => 'Cable UTP']);
        $herramienta = Herramienta::factory()->create(['nombre' => 'Taladro']);
        foreach (['2026-11-10 00:00:00', '2026-11-10 23:59:59', '2026-11-11 00:00:00'] as $fecha) {
            $entrada = MovimientoInventario::create(['tipo' => 'entrada', 'fecha_movimiento' => $fecha, 'registrado_por' => $usuario->id, 'observaciones' => 'Hora '.$fecha]);
            foreach (['insumo' => $insumo, 'herramienta' => $herramienta] as $tipo => $item) {
                $entrada->detalles()->create(['tipo_item' => $tipo, 'item_id' => $item->id, 'cantidad' => 1.5, 'existencia_anterior' => 0, 'existencia_posterior' => 1.5]);
            }
        }
        $filtros = ['usuario' => (string) $usuario->id, 'tipoArticulo' => 'insumo', 'articulo' => 'insumo:'.$insumo->id];
        Livewire::test(Index::class)->set('categoria', 'movimientos')->assertViewHas('reportes', fn (array $reportes): bool => count($reportes) === 6);
        Livewire::test(Generar::class, ['tipo' => 'movimientos.entradas'])
            ->set('desde', '2026-11-10')->set('hasta', '2026-11-10')->call('consultar')->assertHasNoErrors()
            ->assertViewHas('totales', ['Operaciones' => 2])->assertSee('4 registros')
            ->call('modificar')->set('filtros', $filtros)->call('consultar')->assertHasNoErrors()
            ->assertSee('2 registros')->assertSee('Cable UTP')->assertDontSee('Taladro')->assertDontSee('Hora 2026-11-11')
            ->assertViewHas('resultados', fn ($pagina): bool => $pagina[0]['anterior'] === 0.0 && $pagina[0]['posterior'] === 1.5);
        $parametros = [...$filtros, 'desde' => '2026-11-10', 'hasta' => '2026-11-10'];
        $this->get(route('reportes.exportar', ['movimientos.entradas', 'pdf', 'filtros' => $parametros]))
            ->assertOk()->assertSee('10/11/2026 — 10/11/2026')->assertSee('Cable UTP')->assertDontSee('Taladro')->assertDontSee('Hora 2026-11-11');
        $this->get(route('reportes.exportar', ['movimientos.entradas', 'excel', 'filtros' => ['desde' => '2026-12-01', 'hasta' => '2026-11-30']]))->assertUnprocessable();
    }

    public function test_salidas_respetan_destino_receptor_motivo_y_saldos_historicos(): void
    {
        $usuario = $this->iniciarSesion();
        $insumo = Insumo::factory()->create(['cantidad_actual' => 30]);
        $destino = Departamento::factory()->create();
        foreach ([$destino->id, null] as $id) {
            $salida = MovimientoInventario::create(['tipo' => 'salida', 'fecha_movimiento' => now(), 'registrado_por' => $usuario->id,
                'departamento_destino_id' => $id, 'persona_recibe' => $id ? 'Ana Torres' : 'Otro receptor', 'motivo' => 'Instalación de red']);
            $salida->detalles()->create(['tipo_item' => 'insumo', 'item_id' => $insumo->id, 'cantidad' => 2, 'existencia_anterior' => 6, 'existencia_posterior' => 4]);
        }
        Livewire::test(Generar::class, ['tipo' => 'movimientos.salidas'])->set('filtros.departamento', (string) $destino->id)
            ->call('consultar')->assertHasNoErrors()->assertSee('Ana Torres')->assertDontSee('Otro receptor')->assertSee('Instalación de red')
            ->assertViewHas('resultados', fn ($pagina): bool => $pagina[0]['posterior'] === 4.0)
            ->call('modificar')->set('filtros.departamento', 'sin-destino')->call('consultar')->assertSee('Otro receptor')->assertDontSee('Ana Torres');
    }

    public function test_prestamos_y_devoluciones_separan_detalles_entregas_parciales_y_registros_antiguos(): void
    {
        $usuario = $this->iniciarSesion();
        $destino = Departamento::factory()->create();
        $equipo = Equipo::factory()->create(['numero_inventario' => 'INV-100']);
        $herramienta = Herramienta::factory()->create(['nombre' => 'Pinza de prueba']);
        $datos = ['fecha_prestamo' => '2026-11-01', 'fecha_prevista_devolucion' => now()->addDay(), 'registrado_por' => $usuario->id,
            'departamento_destino_id' => $destino->id, 'persona_recibe' => 'Persona responsable'];
        $prestamo = Prestamo::create([...$datos, 'estado' => 'activo']);
        $detalle = $prestamo->detalles()->create(['herramienta_id' => $herramienta->id, 'cantidad_prestada' => 6, 'cantidad_devuelta' => 3, 'estado' => 'prestado']);
        foreach ([1, 2] as $cantidad) {
            $detalle->devoluciones()->create(['cantidad' => $cantidad, 'recibido_por' => $usuario->id, 'fecha_devolucion' => '2026-11-0'.($cantidad + 1), 'observaciones' => 'Parcial '.$cantidad]);
        }
        $prestamo->detalles()->create(['equipo_id' => $equipo->id, 'cantidad_prestada' => 1, 'cantidad_devuelta' => 1, 'estado' => 'devuelto',
            'fecha_devolucion' => '2026-11-04', 'recibido_por' => $usuario->id, 'observaciones_devolucion' => 'Devolución antigua']);
        $reserva = Prestamo::create([...$datos, 'estado' => 'pendiente_firma']);
        $reserva->detalles()->create(['equipo_id' => $equipo->id, 'cantidad_prestada' => 1, 'cantidad_devuelta' => 0, 'estado' => 'prestado']);

        Livewire::test(Generar::class, ['tipo' => 'movimientos.prestamos'])->set('filtros.estado', 'activo')->call('consultar')
            ->assertViewHas('totales', ['Operaciones' => 1])->assertSee('2 registros')->assertSee('INV-100')
            ->call('modificar')->set('filtros.tipoArticulo', 'herramienta_cantidad')->set('filtros.articulo', 'herramienta:'.$herramienta->id)
            ->call('consultar')->assertHasNoErrors()->assertDontSee('INV-100')
            ->assertViewHas('resultados', fn ($pagina): bool => $pagina[0]['pendiente'] === 3.0)
            ->call('limpiar')->set('filtros.estado', 'pendiente_firma')->call('consultar')->assertSee('Reservado')
            ->assertViewHas('resultados', fn ($pagina): bool => $pagina[0]['prestado'] === 0.0 && $pagina[0]['pendiente'] === 0.0);

        Livewire::test(Generar::class, ['tipo' => 'movimientos.devoluciones'])
            ->set('filtros', ['prestamo' => (string) $prestamo->id, 'departamento' => (string) $destino->id, 'usuario' => (string) $usuario->id])
            ->call('consultar')->assertHasNoErrors()->assertSee('3 registros')->assertSee('Devolución antigua')->assertSee('Parcial 1')->assertSee('Parcial 2')
            ->call('modificar')->set('desde', '2026-11-03')->set('hasta', '2026-11-03')->call('consultar')
            ->assertSee('1 registro')->assertViewHas('resultados', fn ($pagina): bool => $pagina[0]['devuelto'] === 2.0 && $pagina[0]['pendiente'] === 3.0);
    }

    public function test_recargas_filtran_el_color_del_detalle_y_exportan_porcentajes_y_fechas(): void
    {
        $usuario = $this->iniciarSesion();
        $equipo = Equipo::factory()->create(['numero_inventario' => 'IMP-03']);
        $recarga = RecargaTinta::create(['equipo_id' => $equipo->id, 'realizado_por' => $usuario->id]);
        foreach (['Cian', 'Negro'] as $color) {
            $tinta = Tinta::factory()->create(['nombre' => 'Ref-'.$color, 'color' => $color]);
            $recarga->detalles()->create(['tinta_id' => $tinta->id, 'porcentaje_antes' => 30, 'porcentaje_agregado' => 25, 'porcentaje_despues' => 55]);
        }

        $filtros = ['impresora' => (string) $equipo->id, 'tinta' => 'Ref-Cian', 'color' => 'Cian', 'departamento' => (string) $equipo->departamento_id];
        Livewire::test(Generar::class, ['tipo' => 'movimientos.recargas'])
            ->set('filtros', $filtros)->call('consultar')->assertHasNoErrors()->assertSee('1 registro')->assertSee('Ref-Cian')->assertDontSee('Ref-Negro')
            ->assertViewHas('resultados', fn ($pagina): bool => $pagina[0]['consumo'] === 25.0 && $pagina[0]['nivel_anterior'] === 30.0 && $pagina[0]['nivel_posterior'] === 55.0);

        $respuesta = $this->get(route('reportes.exportar', ['movimientos.recargas', 'excel', 'filtros' => $filtros]))->assertDownload();
        $archivo = tempnam(sys_get_temp_dir(), 'recargas-');
        file_put_contents($archivo, $respuesta->streamedContent());
        $lector = new Reader;
        try {
            $lector->open($archivo);
            $filas = [];
            foreach ($lector->getSheetIterator() as $hoja) {
                foreach ($hoja->getRowIterator() as $fila) {
                    $filas[] = $fila->toArray();
                }
                break;
            }
            $this->assertCount(2, $filas);
            $this->assertInstanceOf(\DateTimeInterface::class, $filas[1][1]);
            $this->assertSame([0.25, 0.3, 0.55], array_slice($filas[1], 7, 3));
        } finally {
            $lector->close();
            unlink($archivo);
        }

        Livewire::test(Generar::class, ['tipo' => 'movimientos.historial'])->set('filtros.movimiento', 'recarga')->call('consultar')
            ->assertSee('2 registros')->assertViewHas('resultados', fn ($pagina): bool => $pagina[0]['anterior'] === null && $pagina[0]['posterior'] === null);
    }

    public function test_historial_oculta_operaciones_restringidas_y_conserva_aperturas(): void
    {
        $usuario = $this->iniciarSesion();
        $insumo = Insumo::factory()->create();
        foreach (['apertura', 'entrada'] as $tipo) {
            $movimiento = MovimientoInventario::create(['tipo' => $tipo, 'fecha_movimiento' => now(), 'registrado_por' => $usuario->id, 'observaciones' => 'Nota de '.$tipo]);
            $movimiento->detalles()->create(['tipo_item' => 'insumo', 'item_id' => $insumo->id, 'cantidad' => 3, 'existencia_anterior' => 0, 'existencia_posterior' => 3]);
        }
        Role::findByName(User::ROL_TECNICO)->revokePermissionTo(['movimientos.entradas.ver', 'movimientos.salidas.exportar']);
        $this->actingAs($usuario->fresh());
        $this->get(route('reportes.generar', 'movimientos.entradas'))->assertNotFound();
        $this->get(route('reportes.exportar', ['movimientos.salidas', 'excel']))->assertForbidden();
        Livewire::test(Generar::class, ['tipo' => 'movimientos.historial'])->call('consultar')
            ->assertHasNoErrors()->assertSee('Nota de apertura')->assertDontSee('Nota de entrada')->assertDontSee('Exportar Excel');
        $this->get(route('reportes.exportar', ['movimientos.historial', 'excel']))->assertForbidden();
        $this->get(route('reportes.exportar', ['movimientos.historial', 'pdf', 'filtros' => ['movimiento' => 'salida']]))->assertForbidden();
        $this->get(route('reportes.exportar', ['movimientos.historial', 'pdf', 'filtros' => ['movimiento' => 'apertura']]))
            ->assertOk()->assertSee('Nota de apertura')->assertDontSee('Nota de entrada');
    }
}
