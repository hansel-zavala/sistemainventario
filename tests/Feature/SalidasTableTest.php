<?php

namespace Tests\Feature;

use App\Livewire\Movimientos\Salidas\Index;
use App\Models\Departamento;
use App\Models\Herramienta;
use App\Models\Insumo;
use App\Models\MovimientoInventario;
use App\Models\Prestamo;
use App\Models\Tinta;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\Movimientos\Salidas\SalidasTable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SalidasTableTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function migrateFreshUsing(): array
    {
        return ['--realpath' => true, '--path' => array_values(array_filter(
            glob(database_path('migrations/*.php')),
            fn (string $path): bool => ! str_contains($path, '082647_upgrade_prestamos'),
        ))];
    }

    public function test_exit_filters_combine_destination_date_and_matching_article_type(): void
    {
        $user = User::factory()->conRol()->create(['name' => 'Ana Responsable', 'activo' => true]);
        $tool = Herramienta::factory()->create(['nombre' => 'Taladro', 'codigo_interno' => 'HT-427']);
        $ink = Tinta::factory()->create(['nombre' => 'Botella Epson', 'color' => 'Cian']);
        $department = Departamento::factory()->create(['nombre' => 'Archivo', 'sigla' => 'AR', 'activo' => false]);
        $entry = $this->entry($user, '2026-11-02 23:59:59', [['herramienta', $tool->id], ['tinta', $ink->id]], 'Pedido central', $department->id);
        $withoutDestination = $this->entry($user, '2026-11-02 20:00:00', [['tinta', $ink->id]]);

        Livewire::actingAs($user)->test(Index::class)
            ->set('buscar', 'HT-427')->assertSee('Salida #'.$entry->id)->assertSee('Botella Epson — Cian')
            ->set('tipoArticulo', 'tinta')->assertSee('0 resultados')
            ->set('buscar', 'Cian')->assertSee('Salida #'.$entry->id)->assertSee('Taladro')
            ->set('buscar', 'Pedido central')->assertSee('Salida #'.$entry->id)
            ->set('buscar', 'Ana Responsable')->assertSee('Salida #'.$entry->id)
            ->set('destino', (string) $department->id)->assertSee('Departamento destino: Archivo (AR)')
            ->assertDontSee('Salida #'.$withoutDestination->id)
            ->set('desde', '2026-11-02')->set('hasta', '2026-11-02')->assertSee('Página 1 de 1')
            ->set('desde', '2026-11-03')->assertSee('La fecha final debe ser igual o posterior a la fecha inicial.')
            ->assertSee('disabled @click="menu = menu', false)
            ->call('removeFilter', 'desde')->assertSee('Página 1 de 1')->assertSee('Tipo de artículo: Tinta')
            ->set('destino', SalidasTable::NO_DESTINATION)->assertSee('Salida #'.$withoutDestination->id)->assertDontSee('Salida #'.$entry->id)
            ->call('clearFilters')->assertSet('buscar', 'Ana Responsable')->assertDontSee('salidas-filter-chip-', false);
    }

    #[TestWith(['csv'])]
    #[TestWith(['xlsx'])]
    #[TestWith(['print'])]
    public function test_export_includes_every_matching_exit_and_its_complete_details(string $format): void
    {
        $user = User::factory()->conRol()->create(['activo' => true]);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect();
        $item = Insumo::factory()->create(['nombre' => 'Papel carta']);
        $department = Departamento::factory()->create(['nombre' => 'Archivo', 'sigla' => 'AR', 'activo' => false]);
        $first = $this->entry($user, '2026-11-01 00:00:00', [['insumo', $item->id], ['tinta', 999999]], 'Inicio de mes', $department->id);
        for ($index = 0; $index < 10; $index++) {
            $last = $this->entry($user, '2026-11-02 23:59:59', [['insumo', $item->id]], 'Fin del rango', $department->id);
        }
        $this->entry($user, '2026-11-03 00:00:00', [['insumo', $item->id]], 'Fuera del rango', $department->id);
        $this->entry($user, '2026-11-02 19:00:00', [['insumo', $item->id]], 'Otro destino');

        $response = $this->get(route('movimientos.salidas.exportar', [
            'buscar' => 'Papel carta', 'destino' => $department->id, 'tipoArticulo' => 'insumo', 'desde' => '2026-11-01', 'hasta' => '2026-11-02',
            'format' => $format, 'columns' => array_keys(SalidasTable::COLUMNS),
        ]))->assertOk();

        if ($format === 'print') {
            $response->assertSeeInOrder(['Departamento de Informática', 'Salidas de inventario', 'Fin del rango', 'Inicio de mes', 'Artículo no disponible'])
                ->assertSee('Archivo (AR)')->assertSee('Laura Receptora')->assertSee('Reposición')
                ->assertDontSee('Fuera del rango')->assertDontSee('Otro destino');

            return;
        }

        $rows = $format === 'xlsx' ? $this->spreadsheetRows($response->streamedContent())
            : array_map(fn (string $line): array => str_getcsv($line, ',', '"', ''), preg_split('/\r?\n/', trim($response->streamedContent())));
        $this->assertCount(16, $rows);
        $this->assertSame('Municipalidad de La Ceiba', $rows[1][$format === 'xlsx' ? 1 : 0]);
        $this->assertSame((string) $last->id, (string) $rows[4][0]);
        $this->assertSame((string) $first->id, (string) $rows[15][0]);
        $this->assertSame(['Archivo (AR)', 'Laura Receptora', 'Reposición'], array_slice($rows[15], 3, 3));
        $this->assertSame('Artículo no disponible', $rows[15][7]);
    }

    public function test_pagination_stays_visible_and_resets_when_the_search_changes(): void
    {
        $user = User::factory()->conRol()->create(['activo' => true]);
        $item = Insumo::factory()->create(['nombre' => 'Papel carta']);
        for ($index = 0; $index < 11; $index++) {
            $this->entry($user, '2026-11-01 00:00:00', [['insumo', $item->id]]);
        }

        Livewire::actingAs($user)->test(Index::class)
            ->assertSee('Mostrando 10 de 11 salidas encontradas')->call('nextPage')->assertSee('Página 2 de 2')
            ->set('buscar', 'No hay coincidencia')->assertSet('paginators.page', 1)->assertSee('0 resultados')
            ->assertSee('wire:click="previousPage" disabled', false)->assertSee('wire:click="nextPage" disabled', false);
    }

    public function test_invalid_export_range_and_destination_are_rejected_by_the_server(): void
    {
        $user = User::factory()->conRol()->create(['activo' => true]);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect();

        $this->getJson(route('movimientos.salidas.exportar', ['desde' => '2026-11-02', 'hasta' => '2026-11-01', 'destino' => 999999, 'columns' => ['salida']]))
            ->assertUnprocessable()->assertJsonValidationErrors(['hasta', 'destino']);
    }

    public function test_una_salida_fallida_revierte_incluso_los_articulos_ya_descontados(): void
    {
        $usuario = User::factory()->conRol()->create();
        $primero = Insumo::factory()->create(['cantidad_actual' => '0.30']);
        $segundo = Insumo::factory()->create(['cantidad_actual' => '0.10']);
        $formulario = Livewire::actingAs($usuario)->test(Index::class)->call('nuevaSalida')
            ->set('departamentoDestinoId', (string) Departamento::factory()->create()->id)
            ->set('personaRecibe', 'Laura')->set('motivo', 'Reposición')
            ->set('detalles.0.tipo_item', 'insumo')->set('detalles.0.item_id', (string) $primero->id)
            ->set('detalles.0.cantidad', '0.20')->call('agregarDetalle')
            ->set('detalles.1.tipo_item', 'insumo')->set('detalles.1.item_id', (string) $segundo->id)
            ->set('detalles.1.cantidad', '0.11');

        $formulario->call('guardarSalida')->assertHasErrors('detalles.1.cantidad');
        $this->assertDatabaseCount('movimientos_inventario', 0);
        $this->assertDatabaseCount('movimiento_inventario_detalles', 0);
        $this->assertSame('0.30', $primero->refresh()->cantidad_actual);

        $formulario->set('detalles.1.cantidad', '0.10')->call('guardarSalida')->assertHasNoErrors();
        $this->assertSame('0.10', $primero->refresh()->cantidad_actual);
        $this->assertSame('0.00', $segundo->refresh()->cantidad_actual);
    }

    public function test_new_exit_deducts_inventory_and_appears_in_the_list(): void
    {
        $user = User::factory()->conRol()->create(['activo' => true]);
        $item = Insumo::factory()->create(['cantidad_actual' => 10, 'nombre' => 'Papel carta']);

        $department = Departamento::factory()->create(['nombre' => 'Archivo', 'sigla' => 'AR']);

        Livewire::actingAs($user)->test(Index::class)->call('nuevaSalida')
            ->set('departamentoDestinoId', (string) $department->id)->set('personaRecibe', 'Laura')->set('motivo', 'Reposición')
            ->set('observaciones', 'Entrega confirmada.')
            ->set('detalles.0.tipo_item', 'insumo')->set('detalles.0.item_id', (string) $item->id)
            ->set('detalles.0.cantidad', '0.001')->call('guardarSalida')
            ->assertHasErrors(['detalles.0.cantidad' => 'decimal'])
            ->set('detalles.0.cantidad', '11')->call('guardarSalida')
            ->assertHasErrors('detalles.0.cantidad')
            ->assertDispatched('toast', type: 'warning', message: 'La cantidad solicitada supera la existencia disponible.')
            ->set('detalles.0.cantidad', '3')->call('guardarSalida')
            ->assertHasNoErrors()->assertDispatched('toast', type: 'success', message: 'Salida de inventario registrada correctamente.')
            ->assertSeeHtmlInOrder([
                'Salida #', '1 artículo', 'Registrado por', e($user->name), 'Ver detalle', 'Ocultar',
                'Destino', 'Archivo (AR)', 'Recibe', 'Laura', 'Motivo', 'Reposición',
                'Anterior</th>', 'Salida</th>', 'Posterior</th>',
                'Papel carta', 'Insumo', '10', '− 3', '7', 'Entrega confirmada.',
            ])->assertSee('Página 1 de 1');

        $this->assertDatabaseHas('insumos', ['id' => $item->id, 'cantidad_actual' => 7]);
    }

    public function test_exit_form_shows_available_stock_and_groups_requested_quantities_by_unit(): void
    {
        $user = User::factory()->conRol()->create(['activo' => true]);
        $department = Departamento::factory()->create();
        $unit = UnidadMedida::factory()->create(['nombre_singular' => 'Pieza', 'nombre_plural' => 'Piezas']);
        $tool = Herramienta::factory()->for($unit, 'unidadMedida')->create(['cantidad_actual' => 10]);
        $ink = Tinta::factory()->create(['botellas_completas' => 4, 'porcentaje_botella_abierta' => 50]);
        $loan = Prestamo::create([
            'departamento_destino_id' => $department->id,
            'persona_recibe' => 'Ana Responsable',
            'fecha_prestamo' => '2026-11-08',
            'fecha_prevista_devolucion' => '2026-11-10',
            'estado' => 'activo',
            'registrado_por' => $user->id,
        ]);
        $loan->detalles()->create([
            'herramienta_id' => $tool->id, 'cantidad_prestada' => 3, 'cantidad_devuelta' => 1, 'estado' => 'prestado',
        ]);

        $form = Livewire::actingAs($user)->test(Index::class)->call('nuevaSalida')
            ->call('agregarDetalle')
            ->set('detalles.0.tipo_item', 'herramienta')->set('detalles.0.item_id', (string) $tool->id)->set('detalles.0.cantidad', '2')
            ->set('detalles.1.tipo_item', 'tinta')->set('detalles.1.item_id', (string) $ink->id)->set('detalles.1.cantidad', '1');

        $form->assertSeeText('8 piezas')->assertSeeText('4 botellas')
            ->assertSeeText('2 piezas')->assertSeeText('1 botella');
    }

    public function test_exit_with_two_articles_shows_both_stock_changes_without_expanding(): void
    {
        $user = User::factory()->conRol()->create(['activo' => true]);
        $tool = Herramienta::factory()->create(['nombre' => 'Taladro de banco']);
        $supply = Insumo::factory()->create(['nombre' => 'Cinta de embalaje']);
        $exit = $this->entry($user, '2026-11-02 14:11:00', [
            ['herramienta', $tool->id],
            ['insumo', $supply->id],
        ]);

        Livewire::actingAs($user)->test(Index::class)
            ->assertSeeHtmlInOrder([
                "Salida #{$exit->id}", '2 artículos', 'Anterior</th>', 'Salida</th>', 'Posterior</th>',
                'Taladro de banco', 'Herramienta', '7', '− 2', '5',
                'Cinta de embalaje', 'Insumo', '7', '− 2', '5',
            ])
            ->assertDontSeeHtml('aria-controls="salidas-movimiento-'.$exit->id.'-detail"');
    }

    #[TestWith([3, 'Y 1 artículo más…'])]
    #[TestWith([4, 'Y 2 artículos más…'])]
    public function test_exit_with_more_than_two_articles_previews_two_and_keeps_all_articles_in_the_detail(int $articleCount, string $remainingLabel): void
    {
        $user = User::factory()->conRol()->create(['activo' => true]);
        $tool = Herramienta::factory()->create(['nombre' => 'Taladro de banco']);
        $ink = Tinta::factory()->create(['nombre' => 'Botella Epson', 'color' => 'Cian']);
        $supply = Insumo::factory()->create(['nombre' => 'Cinta de embalaje']);
        $exit = $this->entry($user, '2026-11-02 14:11:00', array_slice([
            ['herramienta', $tool->id],
            ['tinta', $ink->id],
            ['insumo', $supply->id],
            ['insumo', 999999],
        ], 0, $articleCount));
        $hiddenArticles = array_slice(['Cinta de embalaje', 'Artículo no disponible'], 0, $articleCount - 2);

        $history = Livewire::actingAs($user)->test(Index::class);

        $history->assertSeeHtmlInOrder([
            "Salida #{$exit->id}", "$articleCount artículos", '02/11/2026 · 14:11', 'Registrado por', e($user->name),
            'Ver detalle', 'Ocultar', 'Sin destino',
            'x-show="!expanded"', 'Anterior</th>', 'Salida</th>', 'Posterior</th>',
            'Taladro de banco', '7', '− 2', '5', 'Botella Epson — Cian', '7', '− 2', '5',
            $remainingLabel, 'x-show="expanded" style="display: none"', 'Artículos registrados',
            'Anterior</th>', 'Salida</th>', 'Posterior</th>',
            'Taladro de banco', 'Botella Epson — Cian', ...$hiddenArticles,
        ])->assertDontSeeText('Ver registro completo');
        foreach ($hiddenArticles as $article) {
            $this->assertSame(1, substr_count($history->html(true), $article));
        }
    }

    private function entry(User $user, string $date, array $items, ?string $notes = null, ?int $department = null): MovimientoInventario
    {
        $entry = MovimientoInventario::create(['tipo' => 'salida', 'registrado_por' => $user->id, 'fecha_movimiento' => $date, 'observaciones' => $notes, 'departamento_destino_id' => $department, 'persona_recibe' => 'Laura Receptora', 'motivo' => 'Reposición']);
        foreach ($items as [$type, $id]) {
            $entry->detalles()->create(['tipo_item' => $type, 'item_id' => $id, 'cantidad' => 2, 'existencia_anterior' => 7, 'existencia_posterior' => 5]);
        }

        return $entry;
    }

    private function spreadsheetRows(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'salidas-');
        file_put_contents($path, $content);
        $reader = new Reader;
        try {
            $reader->open($path);
            $rows = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row->toArray();
                }
            }

            return $rows;
        } finally {
            $reader->close();
            unlink($path);
        }
    }
}
