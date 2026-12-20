<?php

namespace Tests\Feature;

use App\Livewire\Historial\Movimientos\Index;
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
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class HistorialMovimientosTableTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function migrateFreshUsing(): array
    {
        return ['--realpath' => true, '--path' => array_values(array_filter(
            glob(database_path('migrations/*.php')),
            fn (string $path): bool => ! str_contains($path, '082647_upgrade_prestamos'),
        ))];
    }

    #[TestWith(['apertura', 0, 5, 'Apertura de inventario', 'blue', '+5.00'])]
    #[TestWith(['entrada', 4.90, 9.90, 'Entrada de inventario', 'emerald', '+5.00'])]
    #[TestWith(['salida', 10, 5, 'Salida de inventario', 'red', '-5.00', 'Instalación de red'])]
    public function test_inventory_movement_details_show_the_recorded_stock_and_operation(
        string $type,
        float $before,
        float $after,
        string $title,
        string $color,
        string $change,
        ?string $reason = null,
    ): void {
        $user = User::factory()->conRol()->create(['activo' => true]);
        $item = Insumo::factory()->create(['nombre' => 'Conector RJ45', 'creado_por' => $user->id]);
        $department = $reason === null ? null : Departamento::factory()->create(['nombre' => 'Informática']);
        $movement = MovimientoInventario::create([
            'tipo' => $type,
            'fecha_movimiento' => '2026-12-02 15:30:00',
            'registrado_por' => $user->id,
            'departamento_destino_id' => $department?->id,
            'motivo' => $reason,
            'observaciones' => 'Operación registrada',
        ]);
        $itemDetail = $movement->detalles()->create([
            'tipo_item' => 'insumo', 'item_id' => $item->id, 'cantidad' => 5,
            'existencia_anterior' => $before, 'existencia_posterior' => $after,
        ]);

        $page = Livewire::actingAs($user)->test(Index::class)->set('filtroTipo', $type)
            ->assertSeeHtml("verDetalle('inventario', {$itemDetail->id})")
            ->call('verDetalle', 'inventario', $itemDetail->id)
            ->assertSeeHtmlInOrder([
                'id="detalle-movimiento-titulo"', "bg-{$color}-100 text-{$color}-800", $title, '02/12/2026', '15:30',
                'Conector RJ45', 'Cantidad del movimiento', $user->name, 'Balance de inventario',
                'Existencia anterior', number_format($before, 2, '.', ''), 'Existencia posterior', number_format($after, 2, '.', ''),
                'Variación de existencias', $change.' unidades',
                ...($reason === null ? [] : ['Información de la operación', 'Informática', 'Motivo', $reason]),
                'Descripción del movimiento', 'Operación registrada', 'Copiar información',
            ]);

        $page->call('cerrarDetalle')->assertDontSee('Detalle de movimiento')->assertSet('filtroTipo', $type);
    }

    public function test_refill_details_show_the_recorded_ink_levels_and_printer(): void
    {
        $user = User::factory()->conRol()->create(['activo' => true]);
        $printer = Equipo::factory()->create(['numero_inventario' => 'IMP-421518', 'creado_por' => $user->id]);
        $ink = Tinta::factory()->create(['nombre' => 'Epson 544', 'color' => 'Amarillo', 'creado_por' => $user->id]);
        $refill = RecargaTinta::create(['equipo_id' => $printer->id, 'realizado_por' => $user->id]);
        $itemDetail = $refill->detalles()->create([
            'tinta_id' => $ink->id, 'porcentaje_antes' => 60, 'porcentaje_agregado' => 40, 'porcentaje_despues' => 100,
        ]);

        Livewire::actingAs($user)->test(Index::class)->call('verDetalle', 'recargas', $itemDetail->id)
            ->assertSeeHtmlInOrder([
                'id="detalle-movimiento-titulo"', 'bg-indigo-100 text-indigo-800', 'Recarga de tinta', 'Epson 544 - Amarillo',
                '40.00', '% de botella', 'Sin balance de inventario registrado', 'Nivel de tinta de la impresora',
                'aria-valuenow="60"', 'aria-valuenow="100"', '+40.00 puntos porcentuales',
                'Recarga #'.$refill->id, 'Número de inventario de impresora', 'IMP-421518', 'Color', 'Amarillo',
            ]);
    }

    public function test_filters_find_asset_codes_and_export_the_full_ordered_history(): void
    {
        $user = User::factory()->conRol()->create(['name' => 'Ana Responsable', 'activo' => true]);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $tool = Herramienta::factory()->create(['nombre' => 'Taladro', 'codigo_interno' => 'HT-427']);
        foreach (range(1, 11) as $day) {
            $movement = MovimientoInventario::create([
                'tipo' => 'entrada', 'fecha_movimiento' => sprintf('2026-11-%02d 23:59:59', $day),
                'registrado_por' => $user->id, 'observaciones' => sprintf('Entrega %02d', $day),
            ]);
            $movement->detalles()->create(['tipo_item' => 'herramienta', 'item_id' => $tool->id, 'cantidad' => 1, 'existencia_anterior' => 1, 'existencia_posterior' => 2]);
        }

        Livewire::actingAs($user)->test(Index::class)
            ->set('buscar', 'HT-427')->set('filtroTipo', 'entrada')->set('filtroArticuloTipo', 'herramienta')
            ->set('filtroResponsable', (string) $user->id)->set('desde', '2026-11-01')->set('hasta', '2026-11-11')
            ->assertSee('Mostrando 10 de 11 movimientos encontrados')->assertDontSee('Entrega 01')
            ->call('nextPage')->assertSee('Entrega 01')->set('orden', 'antiguos')->assertSee('Página 1 de 2')
            ->assertSee('Entrega 01')->assertDontSee('Entrega 11')
            ->set('desde', '2026-11-12')->assertSee('La fecha final debe ser igual o posterior a la fecha inicial.')
            ->assertSee('disabled @click="menu = menu', false)
            ->call('clearFilters')->assertSet('buscar', 'HT-427')->assertSet('orden', 'recientes');

        $params = ['buscar' => 'HT-427', 'filtroTipo' => 'entrada', 'filtroArticuloTipo' => 'herramienta',
            'filtroResponsable' => $user->id, 'desde' => '2026-11-01', 'hasta' => '2026-11-11', 'orden' => 'antiguos',
            'columns' => ['detalle', 'responsable', 'anterior', 'posterior']];
        $this->get(route('historial.movimientos.exportar', [...$params, 'format' => 'print']))->assertOk()
            ->assertSeeInOrder(['Municipalidad de La Ceiba', 'Historial de movimientos', 'Entrega 01', 'Entrega 11'])
            ->assertSee('Fecha del movimiento: 2026-11-01');
        $csv = $this->get(route('historial.movimientos.exportar', [...$params, 'format' => 'csv']))->assertOk()->streamedContent();
        $lines = preg_split('/\r?\n/', trim($csv));
        $this->assertCount(15, $lines);
        $this->assertSame('Municipalidad de La Ceiba', str_getcsv($lines[1], ',', '"', '')[0]);
        $this->assertSame(['Responsable', 'Existencia anterior', 'Existencia posterior', 'Detalles'], str_getcsv($lines[3], ',', '"', ''));
        $xlsx = $this->get(route('historial.movimientos.exportar', [...$params, 'format' => 'xlsx']))->assertOk()->assertDownload()->streamedContent();
        $this->assertStringStartsWith("PK\x03\x04", $xlsx);
    }

    public function test_historical_returns_and_recorded_deliveries_appear_without_duplicates(): void
    {
        $user = User::factory()->conRol()->create(['activo' => true]);
        $department = Departamento::factory()->create();
        $equipment = Equipo::factory()->create(['numero_serie' => 'SERIE-HISTORIAL-01']);
        $loan = Prestamo::create(['departamento_destino_id' => $department->id, 'persona_recibe' => 'Recepción',
            'fecha_prestamo' => '2026-11-01', 'fecha_prevista_devolucion' => '2026-11-02', 'estado' => 'completado', 'registrado_por' => $user->id]);

        $modern = $loan->detalles()->create(['equipo_id' => $equipment->id, 'cantidad_prestada' => 1, 'cantidad_devuelta' => 1,
            'estado' => 'devuelto', 'fecha_devolucion' => '2026-11-03', 'recibido_por' => $user->id]);
        $return = $modern->devoluciones()->create(['cantidad' => 1, 'fecha_devolucion' => '2026-11-03', 'recibido_por' => $user->id, 'observaciones' => 'Entrega registrada']);
        $historical = $loan->detalles()->create(['equipo_id' => $equipment->id, 'cantidad_prestada' => 1, 'cantidad_devuelta' => 1,
            'estado' => 'devuelto', 'fecha_devolucion' => '2026-11-03', 'recibido_por' => $user->id, 'observaciones_devolucion' => 'Entrega anterior al registro de eventos']);

        Livewire::actingAs($user)->test(Index::class)->set('buscar', 'SERIE-HISTORIAL-01')->set('filtroTipo', 'devolucion')
            ->assertSee('Mostrando 2 de 2 movimientos encontrados')->assertSee('Entrega registrada')->assertSee('Devolucion historica')
            ->call('verDetalle', 'devoluciones', $return->id)
            ->assertSeeHtmlInOrder(['id="detalle-movimiento-titulo"', 'bg-teal-100 text-teal-800', 'Devolución de artículo', 'Préstamo #'.$loan->id, 'Entrega registrada'])
            ->call('verDetalle', 'devoluciones_historicas', $historical->id)
            ->assertSeeHtmlInOrder(['id="detalle-movimiento-titulo"', 'Devolución de artículo', 'Devolución histórica', 'Entrega anterior al registro de eventos'])
            ->set('filtroTipo', 'prestamo')->call('verDetalle', 'prestamos', $modern->id)
            ->assertSeeHtmlInOrder(['id="detalle-movimiento-titulo"', 'bg-purple-100 text-purple-800', 'Préstamo de artículo',
                'Préstamo #'.$loan->id, $department->nombre, 'Recepción', 'Devolución prevista', '02/11/2026 00:00'])
            ->call('verDetalle', 'devoluciones_historicas', $modern->id)
            ->assertSee('Este movimiento ya no está disponible.')->assertDontSee('Detalle de movimiento');
    }
}
