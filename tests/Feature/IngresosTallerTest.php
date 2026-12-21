<?php

namespace Tests\Feature;

use App\Livewire\Historial\Movimientos\Index as HistorialMovimientosIndex;
use App\Livewire\Inventario\Equipos\Index as EquiposIndex;
use App\Livewire\Taller\Ingresos\Formulario;
use App\Livewire\Taller\Ingresos\Index as IngresosIndex;
use App\Models\Auditoria;
use App\Models\Categoria;
use App\Models\Departamento;
use App\Models\Equipo;
use App\Models\EquipoTaller;
use App\Models\IngresoTaller;
use App\Models\Marca;
use App\Models\TipoEquipo;
use App\Models\User;
use App\Services\Movimientos\HistorialMovimientosTable;
use App\Services\Taller\ConfiguracionTaller;
use App\Services\Taller\Ingresos\RegistrarIngresoTaller;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class IngresosTallerTest extends TestCase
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

    public function test_list_and_form_are_available_to_workshop_roles_only(): void
    {
        $this->get(route('taller.ingresos.index'))->assertRedirect(route('login'));
        $exportar = route('taller.ingresos.exportar', ['columns' => ['folio']]);
        $this->get($exportar)->assertRedirect(route('login'));

        $ingreso = IngresoTaller::factory()->emitido()->create();
        $this->login(User::factory()->create(['activo' => true]));
        $this->get(route('taller.ingresos.index'))->assertForbidden();
        $this->get(route('taller.ingresos.nuevo'))->assertForbidden();
        $this->get($exportar)->assertForbidden();
        $this->get(route('taller.ingresos.imprimir', $ingreso))->assertForbidden();
        $this->get(route('taller.ingresos.firmado', $ingreso))->assertForbidden();

        $inactivo = $this->usuario('Técnico');
        $inactivo->update(['activo' => false]);
        $this->login($inactivo);
        $this->get(route('taller.ingresos.nuevo'))->assertRedirect(route('login'));

        $this->login($this->usuario('Técnico'));
        $this->get(route('taller.ingresos.index'))->assertOk()->assertSee('Taller')->assertSee('Nuevo ingreso');
        $this->get(route('taller.ingresos.nuevo'))->assertRedirect(route('taller.ingresos.index'));
        $this->get(route('taller.ingresos.index', ['ingreso' => $ingreso->id]))->assertOk()->assertSee($ingreso->folio)
            ->assertSee('Pendiente de firma')->assertDontSee('Etapas del taller');

        $this->login($this->usuario('Administrador'));
        $this->get(route('taller.ingresos.ver', $ingreso))->assertRedirect(route('taller.ingresos.index', ['ingreso' => $ingreso->id]));
    }

    public function test_inventory_search_combines_identifier_type_and_brand_filters(): void
    {
        $usuario = $this->usuario('Técnico');
        $porInventario = Equipo::factory()->create(['numero_inventario' => 'AB-INV', 'numero_serie' => 'SER-001']);
        $porSerie = Equipo::factory()->create([
            'numero_inventario' => 'EQ-002',
            'numero_serie' => 'AB-SER',
            'marca_id' => $porInventario->marca_id,
        ]);
        $otraMarca = Equipo::factory()->create([
            'numero_inventario' => 'EQ-003',
            'numero_serie' => 'AB-OTRA',
            'tipo_equipo_id' => $porSerie->tipo_equipo_id,
        ]);
        $otroTipo = Equipo::factory()->create([
            'numero_inventario' => 'EQ-004',
            'numero_serie' => 'AB-TIPO',
            'marca_id' => $porSerie->marca_id,
        ]);

        Livewire::actingAs($usuario)->test(Formulario::class, ['enModal' => true])
            ->set('buscarEquipo', 'ab-')
            ->assertSee($porInventario->numero_inventario)->assertSee($porSerie->numero_inventario)
            ->set('campoBusquedaEquipo', 'inventario')
            ->assertSee($porInventario->numero_inventario)->assertDontSee($porSerie->numero_inventario)
            ->set('campoBusquedaEquipo', 'serie')
            ->assertDontSee($porInventario->numero_inventario)->assertSee($porSerie->numero_inventario)
            ->set('tipoBusquedaEquipo', $porSerie->tipo_equipo_id)
            ->assertSee($otraMarca->numero_inventario)->assertDontSee($otroTipo->numero_inventario)
            ->set('marcaBusquedaEquipo', $porSerie->marca_id)
            ->assertSee($porSerie->numero_inventario)->assertDontSee($otraMarca->numero_inventario)
            ->set('buscarEquipo', 'sin-coincidencias')
            ->assertSee('No se encontraron equipos que coincidan con la búsqueda.')
            ->set('buscarEquipo', 'ab-')
            ->call('limpiarFiltrosEquipo')
            ->assertSet('buscarEquipo', 'ab-')
            ->assertSee($porInventario->numero_inventario)->assertSee($otraMarca->numero_inventario)
            ->call('seleccionarEquipo', $porSerie->id)
            ->assertSet('datos.numero_serie', $porSerie->numero_serie)
            ->assertSee('Elegir otro equipo')
            ->call('capturarOtroEquipo')
            ->set('buscarEquipo', $porInventario->numero_inventario)
            ->call('seleccionarEquipo', $porInventario->id)
            ->assertSet('datos.numero_inventario', $porInventario->numero_inventario);
    }

    public function test_new_intake_modal_saves_a_draft_without_resetting_the_table(): void
    {
        $usuario = $this->usuario('Técnico');
        $lista = Livewire::actingAs($usuario)->test(IngresosIndex::class)
            ->set('filtroEstado', 'firmado')
            ->call('sortBy', 'folio')
            ->assertDontSeeHtml('id="titulo-modal-ingreso"')
            ->call('abrirNuevoIngreso')
            ->assertSeeHtml('id="titulo-modal-ingreso"')
            ->call('cerrarNuevoIngreso')
            ->assertDontSeeHtml('id="titulo-modal-ingreso"')
            ->call('abrirNuevoIngreso')
            ->assertSeeHtml('id="titulo-modal-ingreso"');

        $formulario = Livewire::test(Formulario::class, ['enModal' => true])
            ->set('datos.entregado_por', 'Ana Flores')
            ->call('emitir')
            ->assertHasErrors('buscarEquipo')->assertDispatched('toast', type: 'warning')
            ->assertSeeHtml('id="titulo-modal-ingreso"')
            ->assertSet('datos.entregado_por', 'Ana Flores')
            ->call('guardarBorrador')
            ->assertHasNoErrors()
            ->assertNoRedirect();

        $borrador = IngresoTaller::query()->sole();
        $this->assertSame('Ana Flores', $borrador->entregado_por);
        $this->assertFalse($borrador->emitido());
        $formulario->assertDispatched('toast', type: 'success', message: 'Se guardó el borrador.')
            ->assertDispatchedTo(IngresosIndex::class, 'taller-borrador-guardado', ingresoId: $borrador->id);

        $lista->dispatch('taller-borrador-guardado', ingresoId: $borrador->id)
            ->assertDontSeeHtml('id="titulo-modal-ingreso"')
            ->assertSeeHtmlInOrder(['wire:click="verIngreso('.$borrador->id.')"', 'Abrir borrador'])
            ->assertDontSee('Continuar borrador')
            ->call('verIngreso', $borrador->id)->assertNoRedirect()
            ->assertSeeHtml('id="titulo-modal-ingreso" class="text-lg font-semibold">Editar borrador</h2>')
            ->call('cerrarDetalleIngreso')->assertDontSeeHtml('id="titulo-modal-ingreso"')
            ->assertDispatched('taller-ingreso-modal-cerrado', ingresoId: $borrador->id)
            ->assertSet('filtroEstado', 'firmado')
            ->assertSet('sortColumn', 'folio')
            ->assertSet('sortDirection', 'asc')
            ->call('removeFilter', 'filtroEstado')
            ->assertSeeHtmlInOrder(['<button type="button" id="editar-ingreso-'.$borrador->id.'"', 'aria-label="Editar borrador '.$borrador->id.'"', '<svg'])
            ->assertDontSeeHtml('href="'.route('taller.ingresos.ver', $borrador).'"');

        Livewire::test(Formulario::class, ['ingreso' => $borrador, 'enModal' => true])
            ->assertSet('datos.entregado_por', 'Ana Flores')
            ->set('datos.entregado_por', 'Ana Flores Martínez')
            ->call('guardarBorrador')->assertNoRedirect()->assertHasNoErrors()
            ->assertDispatchedTo(IngresosIndex::class, 'taller-borrador-guardado', ingresoId: $borrador->id);

        $lista->call('verIngreso', $borrador->id)
            ->dispatch('taller-borrador-guardado', ingresoId: $borrador->id)
            ->assertDontSeeHtml('id="titulo-modal-ingreso"')
            ->assertDispatched('taller-ingreso-modal-cerrado', ingresoId: $borrador->id);
        Livewire::test(Formulario::class, ['ingreso' => $borrador->refresh(), 'enModal' => true])
            ->assertSet('datos.entregado_por', 'Ana Flores Martínez');
        $this->assertDatabaseCount('ingresos_taller', 1);
    }

    public function test_list_opens_the_selected_intake_in_a_detail_modal(): void
    {
        $usuario = $this->usuario('Técnico');
        $ingreso = IngresoTaller::factory()->emitido()->create([
            'color' => 'Gris grafito',
            'numero_serie' => 'SERIE-671',
            'observaciones' => 'Incluye el cargador original.',
            'autorizado_por' => 'Marta Reyes',
        ]);
        $otro = IngresoTaller::factory()->emitido()->create([
            'departamento_id' => $ingreso->departamento_id,
            'observaciones' => 'Sin accesorios.',
        ]);

        Livewire::actingAs($usuario)->test(IngresosIndex::class)
            ->set('departamentoId', (string) $ingreso->departamento_id)
            ->call('sortBy', 'folio')
            ->assertSeeHtml('id="ver-ingreso-'.$ingreso->id.'"')
            ->assertDontSee($ingreso->observaciones)
            ->call('verIngreso', $ingreso->id)
            ->assertNoRedirect()
            ->assertSeeHtmlInOrder(['id="titulo-modal-detalle-ingreso"', 'Detalle de ingreso', 'Orden de ingreso', $ingreso->folio])
            ->assertSee($ingreso->numero_serie)
            ->assertSee($ingreso->color)
            ->assertSee($ingreso->observaciones)
            ->assertSee($ingreso->autorizado_por)
            ->assertSee('Imprimir hoja')
            ->assertSee('Adjuntar hoja firmada')
            ->call('cerrarDetalleIngreso')
            ->assertDontSeeHtml('id="titulo-modal-detalle-ingreso"')
            ->assertDispatched('taller-ingreso-modal-cerrado', ingresoId: $ingreso->id)
            ->assertSet('departamentoId', (string) $ingreso->departamento_id)
            ->assertSet('sortColumn', 'folio')
            ->call('verIngreso', $otro->id)
            ->assertSeeHtmlInOrder(['id="titulo-modal-detalle-ingreso"', 'Orden de ingreso', $otro->folio])
            ->assertSee($otro->observaciones)
            ->assertDontSee($ingreso->observaciones);
    }

    public function test_list_combines_toolbar_filters_and_keeps_them_available_when_columns_are_hidden(): void
    {
        $usuario = $this->usuario('Técnico');
        $departamento = Departamento::factory()->create(['nombre' => 'Archivo histórico', 'activo' => false]);
        $datos = ['tecnico_id' => $usuario->id, 'departamento_id' => $departamento->id, 'tipo_equipo' => 'Escáner histórico'];
        $primero = IngresoTaller::factory()->emitido()->create([...$datos, 'fecha_ingreso' => '2026-11-20 00:00:00']);
        $ultimo = IngresoTaller::factory()->emitido()->create([...$datos, 'fecha_ingreso' => '2026-11-20 23:59:59']);
        IngresoTaller::factory()->emitido()->create([...$datos, 'fecha_ingreso' => '2026-11-19 23:59:59']);
        IngresoTaller::factory()->emitido()->create([...$datos, 'fecha_ingreso' => '2026-11-21 00:00:00']);
        IngresoTaller::factory()->emitido()->create([...$datos, 'fecha_ingreso' => $primero->fecha_ingreso, 'firmado_en' => '2026-11-20 11:00:00']);
        IngresoTaller::factory()->emitido()->create([...$datos, 'fecha_ingreso' => $primero->fecha_ingreso, 'tipo_equipo' => 'Monitor']);
        IngresoTaller::factory()->emitido()->create([...$datos, 'fecha_ingreso' => $primero->fecha_ingreso, 'departamento_id' => Departamento::factory()]);
        $borrador = IngresoTaller::factory()->create([...$datos, 'fecha_ingreso' => $primero->fecha_ingreso]);

        Livewire::actingAs($usuario)->test(IngresosIndex::class)
            ->assertSeeHtml('id="ingresos-taller-filter-tipoEquipo"')
            ->assertSeeHtml('id="ingresos-taller-filter-departamentoId"')
            ->assertSeeHtml('id="ingresos-taller-filter-filtroEstado"')
            ->assertSeeHtml('aria-label="Desde (fecha de ingreso)"')
            ->assertSeeHtml('aria-label="Hasta (fecha de ingreso)"')
            ->assertDontSeeHtml('aria-label="Filtrar por Tipo de equipo"')
            ->assertSee('Filtros')->assertSee('Columnas')->assertSee('Exportar')
            ->call('nextPage')
            ->set('tipoEquipo', 'Escáner histórico')
            ->set('departamentoId', (string) $departamento->id)
            ->set('filtroEstado', 'pendiente')
            ->set('desde', '2026-11-20')
            ->set('hasta', '2026-11-20')
            ->assertSee('Departamento: Archivo histórico')
            ->assertViewHas('ingresos', fn ($rows): bool => $rows->currentPage() === 1 && $rows->pluck('id')->all() === [$ultimo->id, $primero->id])
            ->call('sortBy', 'fecha_ingreso')
            ->assertViewHas('ingresos', fn ($rows): bool => $rows->pluck('id')->all() === [$primero->id, $ultimo->id])
            ->call('setVisibleColumns', ['estado', 'folio', 'archivo_firmado'])
            ->assertSet('visibleColumns', ['folio', 'estado'])
            ->assertSeeHtml('id="ingresos-taller-filter-tipoEquipo"')
            ->assertSee('Tipo de equipo: Escáner histórico')
            ->call('toggleColumn', 'estado')->call('toggleColumn', 'folio')
            ->assertSet('visibleColumns', ['folio'])
            ->set('filtroEstado', 'borrador')
            ->assertViewHas('ingresos', fn ($rows): bool => $rows->pluck('id')->all() === [$borrador->id])
            ->set('desde', '2026-11-21')
            ->assertSee('La fecha final debe ser igual o posterior a la fecha inicial.')
            ->assertSee('Corrija los filtros para ver los ingresos.')
            ->call('removeFilter', 'desde')->assertSet('desde', '')
            ->call('clearFilters')->assertSet('filtroEstado', '')->assertSet('hasta', '');
    }

    public function test_list_export_applies_filters_order_and_columns_across_all_pages(): void
    {
        $usuario = $this->usuario('Técnico');
        $this->login($usuario);
        $departamento = Departamento::factory()->create();
        $datos = [
            'tecnico_id' => $usuario->id, 'departamento_id' => $departamento->id, 'tipo_equipo' => 'Impresora de taller',
            'fecha_ingreso' => '2026-11-20 23:59:59',
        ];
        $ingresos = IngresoTaller::factory()->count(13)->emitido()->create($datos);
        $fueraDelRango = IngresoTaller::factory()->emitido()->create([...$datos, 'fecha_ingreso' => '2026-11-21 00:00:00']);
        $params = [
            'columns' => ['folio', 'estado'], 'tipoEquipo' => 'Impresora de taller', 'departamentoId' => $departamento->id,
            'filtroEstado' => 'pendiente', 'desde' => '2026-11-20', 'hasta' => '2026-11-20',
            'sortColumn' => 'folio', 'sortDirection' => 'asc',
        ];

        $this->get(route('taller.ingresos.exportar', [...$params, 'format' => 'print']))->assertOk()
            ->assertSee('Fecha de ingreso: 2026-11-20')
            ->assertSeeInOrder([$ingresos->first()->folio, $ingresos->last()->folio])
            ->assertDontSee($fueraDelRango->folio)->assertDontSee('Impresora de taller');
        $csv = $this->get(route('taller.ingresos.exportar', [...$params, 'format' => 'csv']))
            ->assertOk()->assertDownload()->streamedContent();
        $lineas = preg_split('/\r?\n/', trim($csv));
        $this->assertCount(17, $lineas);
        $this->assertSame('Municipalidad de La Ceiba', str_getcsv($lineas[1], ',', '"', '')[0]);
        $this->assertStringStartsWith('Folio,Estado', $lineas[3]);
        $xlsx = $this->get(route('taller.ingresos.exportar', [...$params, 'format' => 'xlsx']))
            ->assertOk()->assertDownload()->streamedContent();
        $this->assertStringStartsWith("PK\x03\x04", $xlsx);
        $this->getJson(route('taller.ingresos.exportar', [...$params, 'columns' => ['archivo_firmado'], 'hasta' => '2026-11-19']))
            ->assertUnprocessable()->assertJsonValidationErrors(['columns.0', 'hasta']);
    }

    public function test_incomplete_draft_can_be_reopened_and_issued_using_the_same_record(): void
    {
        $usuario = $this->usuario('Técnico');
        $configuracion = app(ConfiguracionTaller::class);
        $configuracion->guardar(['Encabezado durante el borrador'], null, '');
        Livewire::actingAs($usuario)->test(Formulario::class)
            ->assertSet('tecnicoNombre', $usuario->name)
            ->assertSet('datos.fecha_ingreso', now()->format('Y-m-d\TH:i'))
            ->set('datos.entregado_por', 'Ana Flores')
            ->assertSet('datos.autorizado_por', 'Ana Flores')
            ->call('guardarBorrador')->assertHasNoErrors();

        $ingreso = IngresoTaller::query()->sole();
        $this->assertSame('Borrador', $ingreso->estado());
        $this->assertNull($ingreso->encabezado_emitido_id);
        $this->assertSame($usuario->id, $ingreso->tecnico_id);
        $this->login($usuario);
        $this->get(route('taller.ingresos.imprimir', $ingreso))->assertNotFound();
        $urlBorrador = route('taller.ingresos.index', ['borrador' => $ingreso->id]);
        $this->get(route('taller.ingresos.ver', $ingreso))->assertRedirect($urlBorrador);
        $this->get($urlBorrador)->assertOk()->assertSeeHtml('id="titulo-modal-ingreso"')->assertSee('Ana Flores');
        $lista = Livewire::actingAs($usuario)->test(IngresosIndex::class)
            ->call('verIngreso', $ingreso->id)->assertSeeHtml('id="titulo-modal-ingreso"');

        $tipoEquipo = TipoEquipo::factory()->create();
        $marca = Marca::factory()->create();
        $categoria = Categoria::factory()->create(['aplica_a' => 'equipo']);
        $tipoEquipo->categorias()->attach($categoria);
        $marca->categorias()->attach($categoria);
        $configuracion->guardar(['Encabezado al emitir el ingreso'], null, 'María López');
        Livewire::actingAs($usuario)->test(Formulario::class, ['ingreso' => $ingreso, 'enModal' => true])
            ->assertSet('datos.entregado_por', 'Ana Flores')
            ->assertSet('modoIdentificacion', 'buscar')
            ->set('modoIdentificacion', 'registrar')
            ->assertSeeHtml('id="ingreso-tipo_equipo" x-ref="input" type="text" role="combobox"')
            ->assertSeeHtml('id="ingreso-marca" x-ref="input" type="text" role="combobox"')
            ->assertSee('Número de serie')
            ->call('emitir')->assertHasErrors(['datos.departamento_id', 'datos.categoria_alta_id', 'datos.tipo_equipo', 'datos.marca', 'datos.autoriza_respaldo'])
            ->set('datos.categoria_alta_id', $categoria->id)
            ->assertSee($tipoEquipo->nombre)
            ->assertSee($marca->nombre)
            ->set('datos', [
                ...$this->datos(Departamento::factory()->create()->id),
                'categoria_alta_id' => $categoria->id,
                'tipo_equipo' => $tipoEquipo->nombre,
                'marca' => $marca->nombre,
            ])
            ->call('emitir')->assertHasNoErrors()
            ->assertNoRedirect()
            ->assertDispatchedTo(IngresosIndex::class, 'taller-borrador-emitido', ingresoId: $ingreso->id)
            ->assertSeeHtml('id="titulo-modal-detalle-ingreso"');

        $ingreso->refresh();
        $configuracion->guardar(['Encabezado posterior a la emisión'], null, 'Carlos Ruiz');
        $this->get(route('taller.ingresos.imprimir', $ingreso))->assertOk()
            ->assertSee('Encabezado al emitir el ingreso')
            ->assertDontSee('Encabezado posterior a la emisión')->assertDontSee('Encabezado durante el borrador');
        $lista->dispatch('taller-borrador-emitido', ingresoId: $ingreso->id)
            ->assertSeeHtml('aria-label="Ver ingreso '.$ingreso->folio.'"');
        $this->assertSame('T-0001', $ingreso->folio);
        $this->assertSame(1, $ingreso->revision);
        $this->assertSame($categoria->nombre, $ingreso->categoria_nombre);
        $this->assertNull($ingreso->numero_serie);
        $this->assertSame($tipoEquipo->nombre, $ingreso->tipo_equipo);
        $this->assertSame($marca->nombre, $ingreso->marca);
        $this->assertFalse($ingreso->autoriza_respaldo);
        $this->assertNull($ingreso->numero_inventario);
        $this->assertDatabaseCount('ingresos_taller', 1);
        $this->assertDatabaseEmpty('equipos');

        [$creacion, $edicion] = Auditoria::query()->where('modelo', IngresoTaller::class)->orderBy('id')->get()->all();
        $this->assertSame('creacion', $creacion->accion);
        $this->assertNull($creacion->valores_anteriores);
        $this->assertNull($creacion->valores_nuevos['folio']);
        $this->assertSame('Ana Flores', $creacion->valores_nuevos['entregado_por']);
        $this->assertSame('actualizacion', $edicion->accion);
        $this->assertNull($edicion->valores_anteriores['folio']);
        $this->assertSame('T-0001', $edicion->valores_nuevos['folio']);
        $this->assertArrayNotHasKey('entregado_por', $edicion->valores_nuevos);
    }

    public function test_editing_a_draft_records_only_changed_values(): void
    {
        $usuario = $this->usuario('Técnico');
        $borrador = IngresoTaller::factory()->create(['observaciones' => 'Sin accesorios']);

        Livewire::actingAs($usuario)->test(IngresosIndex::class)
            ->assertSeeHtml('aria-label="Editar borrador '.$borrador->id.'"')
            ->call('editarIngreso', $borrador->id)->assertSee('Editar borrador')->assertSee('Guardar cambios');
        Livewire::test(Formulario::class, ['ingreso' => $borrador, 'enModal' => true, 'editar' => true])
            ->assertSet('datos.observaciones', 'Sin accesorios')
            ->call('guardarBorrador')->assertHasNoErrors();
        $this->assertDatabaseEmpty('auditorias');

        Livewire::test(Formulario::class, ['ingreso' => $borrador, 'enModal' => true, 'editar' => true])
            ->set('datos.observaciones', '')
            ->call('guardarBorrador')->assertHasNoErrors();

        $auditoria = Auditoria::query()->sole();
        $this->assertSame('actualizacion', $auditoria->accion);
        $this->assertSame($usuario->id, $auditoria->usuario_id);
        $this->assertSame(['observaciones' => 'Sin accesorios'], $auditoria->valores_anteriores);
        $this->assertSame(['observaciones' => null], $auditoria->valores_nuevos);
        $this->assertNull($borrador->refresh()->observaciones);
    }

    public function test_intake_displays_only_the_fields_for_the_selected_identification_method(): void
    {
        $formulario = Livewire::actingAs($this->usuario('Técnico'))->test(Formulario::class);

        $formulario->assertSee('Buscar equipo del inventario')
            ->assertSee('Registrar un equipo nuevo')
            ->assertDontSee('Recuperar')
            ->assertSee('id="buscar-equipo-ingreso"', false)
            ->assertDontSee('id="datos-categoria-alta"', false)
            ->call('emitir')->assertHasErrors('buscarEquipo')
            ->set('modoIdentificacion', 'registrar')->assertHasNoErrors()
            ->assertDontSee('id="buscar-equipo-ingreso"', false)
            ->assertSee('Inventario y Taller')->assertSee('Solo Taller')
            ->assertSee('id="datos-categoria-alta"', false)
            ->set('datos.modelo', 'Modelo pendiente')
            ->set('modoIdentificacion', 'buscar')
            ->assertDontSee('id="ingreso-modelo"', false)
            ->call('emitir')->assertHasErrors('buscarEquipo')
            ->set('modoIdentificacion', 'registrar')
            ->assertSet('datos.modelo', 'Modelo pendiente');

        $this->assertDatabaseEmpty('ingresos_taller');
    }

    public function test_issuing_an_inventory_intake_registers_the_equipment_and_retries_keep_one_record(): void
    {
        $usuario = $this->usuario('Técnico');
        $datos = $this->datosAlta();
        $tipoFuera = TipoEquipo::factory()->create();
        $marcaFuera = Marca::factory()->create();

        Livewire::actingAs($usuario)->test(Formulario::class)
            ->set('modoIdentificacion', 'registrar')
            ->assertSet('datos.alta_inventario', '1')
            ->set('datos.categoria_alta_id', $datos['categoria_alta_id'])
            ->assertSee($datos['tipo_equipo'])->assertSee($datos['marca'])
            ->assertDontSee($tipoFuera->nombre)->assertDontSee($marcaFuera->nombre)
            ->set('datos', $datos)
            ->call('guardarBorrador')->assertHasNoErrors();

        $borrador = IngresoTaller::query()->sole();
        $this->assertFalse($borrador->emitido());
        $this->assertDatabaseEmpty('equipos');

        Livewire::test(Formulario::class, ['ingreso' => $borrador, 'enModal' => true])
            ->assertSet('datos.alta_inventario', '1')
            ->assertSet('datos.categoria_alta_id', $datos['categoria_alta_id'])
            ->assertSet('datos.numero_serie', $datos['numero_serie'])
            ->call('emitir')->assertHasNoErrors();

        $ingreso = IngresoTaller::query()->sole();
        $equipo = Equipo::query()->sole();
        $this->assertSame($equipo->id, $ingreso->equipo_id);
        $this->assertSame($datos['numero_serie'], $equipo->numero_serie);
        $this->assertSame($datos['observaciones'], $equipo->observaciones);
        $this->assertDatabaseHas('auditorias', ['modelo' => Equipo::class, 'registro_id' => $equipo->id, 'accion' => 'creacion', 'usuario_id' => $usuario->id]);

        $reintento = app(RegistrarIngresoTaller::class)->guardar(
            $usuario, $borrador->id, $borrador->borrador_token, $borrador->version, $datos, null, null, true,
        );
        $this->assertSame($ingreso->folio, $reintento->folio);
        $this->assertSame(1, $reintento->revision);
        $this->assertDatabaseCount('equipos', 1);
        $this->assertDatabaseCount('ingresos_taller', 1);
        Livewire::test(EquiposIndex::class)->set('buscar', $equipo->numero_inventario)
            ->assertSee($equipo->numero_inventario)->call('verEquipo', $equipo->id)->assertSee($ingreso->folio);
    }

    public function test_inventory_intake_requires_creation_data_and_preserves_input_when_a_number_is_duplicate(): void
    {
        $usuario = $this->usuario('Técnico');
        $equipo = Equipo::factory()->create(['numero_inventario' => 'INV-YA-EXISTE', 'numero_serie' => 'SERIE-YA-EXISTE']);
        $datos = $this->datosAlta();
        $marcaIncompatible = Marca::factory()->create();

        Livewire::actingAs($usuario)->test(Formulario::class)
            ->set('modoIdentificacion', 'registrar')
            ->set('datos', [...$datos, 'categoria_alta_id' => null, 'numero_serie' => null])
            ->call('emitir')->assertHasErrors(['datos.categoria_alta_id', 'datos.numero_serie'])
            ->set('datos', [...$datos, 'marca' => $marcaIncompatible->nombre])
            ->call('emitir')->assertHasErrors('datos.marca')
            ->set('datos', [...$datos, 'numero_inventario' => 'inv-ya-existe'])
            ->call('emitir')->assertHasErrors('datos.numero_inventario')
            ->assertSet('datos.modelo', $datos['modelo'])
            ->set('datos.numero_inventario', $datos['numero_inventario'])
            ->set('datos.numero_serie', 'serie-ya-existe')
            ->call('emitir')->assertHasErrors('datos.numero_serie')
            ->assertSet('datos.numero_inventario', $datos['numero_inventario']);

        $this->assertDatabaseCount('equipos', 1);
        $this->assertDatabaseEmpty('ingresos_taller');
        $this->assertDatabaseMissing('equipos', ['numero_inventario' => $datos['numero_inventario']]);
    }

    public function test_manual_intakes_reject_inactive_and_unknown_catalog_values(): void
    {
        $tipoInactivo = TipoEquipo::factory()->create(['activo' => false]);
        $marcaInactiva = Marca::factory()->create(['activo' => false]);

        Livewire::actingAs($this->usuario('Técnico'))->test(Formulario::class)
            ->set('modoIdentificacion', 'registrar')
            ->assertDontSee($tipoInactivo->nombre)
            ->assertDontSee($marcaInactiva->nombre)
            ->set('datos.tipo_equipo', $tipoInactivo->nombre)
            ->set('datos.marca', 'Marca de texto libre')
            ->call('guardarBorrador')->assertHasErrors(['datos.tipo_equipo' => 'in', 'datos.marca' => 'in'])
            ->set('datos.tipo_equipo', 'Tipo de texto libre')
            ->set('datos.marca', $marcaInactiva->nombre)
            ->call('guardarBorrador')->assertHasErrors(['datos.tipo_equipo' => 'in', 'datos.marca' => 'in']);

        $this->assertDatabaseEmpty('ingresos_taller');
    }

    public function test_workshop_only_filters_catalogs_and_keeps_a_serial_in_the_draft_and_intake(): void
    {
        $datos = $this->datosAlta();
        $otraCategoria = Categoria::factory()->create(['aplica_a' => 'equipo']);
        $otraMarca = Marca::factory()->create();
        $otroTipo = TipoEquipo::factory()->create();
        $otraMarca->categorias()->attach($otraCategoria);
        $otroTipo->categorias()->attach($otraCategoria);
        $usuario = $this->usuario('Técnico');

        Livewire::actingAs($usuario)->test(Formulario::class)
            ->set('modoIdentificacion', 'registrar')
            ->set('datos', [...$datos, 'alta_inventario' => '0', 'numero_inventario' => null])
            ->assertSee($datos['marca'])->assertDontSee($otraMarca->nombre)
            ->set('datos.categoria_alta_id', $otraCategoria->id)
            ->assertSet('datos.tipo_equipo', null)->assertSet('datos.marca', null)
            ->assertSet('datos.numero_serie', $datos['numero_serie'])
            ->assertSee($otroTipo->nombre)->assertSee($otraMarca->nombre)
            ->set('datos.tipo_equipo', $otroTipo->nombre)
            ->set('datos.marca', $datos['marca'])
            ->call('emitir')->assertHasErrors('datos.marca')
            ->set('datos.marca', $otraMarca->nombre)
            ->call('guardarBorrador')->assertHasNoErrors();

        $ingreso = IngresoTaller::query()->sole();
        Livewire::test(Formulario::class, ['ingreso' => $ingreso, 'enModal' => true])
            ->assertSet('datos.categoria_alta_id', $otraCategoria->id)
            ->assertSet('datos.numero_serie', $datos['numero_serie'])
            ->call('emitir')->assertHasNoErrors();

        $otraCategoria->update(['nombre' => 'Categoría renombrada']);
        Livewire::test(Formulario::class, ['ingreso' => $ingreso->refresh(), 'enModal' => true])
            ->assertSee($ingreso->categoria_nombre)
            ->assertSee($datos['numero_serie'])
            ->assertDontSee('Categoría renombrada');
        $this->assertDatabaseEmpty('equipos');
    }

    public function test_quick_catalogs_create_and_link_options_without_losing_the_intake_fields(): void
    {
        $usuario = $this->usuario('Técnico');
        $tipoExistente = TipoEquipo::factory()->create();
        $marcaExistente = Marca::factory()->create();
        $formulario = Livewire::actingAs($usuario)->test(Formulario::class)
            ->set('modoIdentificacion', 'registrar')
            ->set('datos.entregado_por', 'Ana Flores')
            ->set('datos.numero_serie', 'SERIE-RAPIDA')
            ->call('abrirModalCatalogo', 'tipo_equipo')
            ->set('nuevoNombreCatalogo', 'Impresora rápida')
            ->call('guardarCatalogoRapido')->assertHasErrors('nuevoNombreCatalogo')
            ->call('cerrarModalCatalogo')
            ->call('abrirModalCatalogo', 'categoria')
            ->set('nuevoNombreCatalogo', 'Equipos de impresión')
            ->call('guardarCatalogoRapido')->assertHasNoErrors();

        $categoria = Categoria::where('nombre', 'Equipos de impresión')->sole();
        $formulario->assertSet('datos.categoria_alta_id', $categoria->id)
            ->call('abrirModalCatalogo', 'tipo_equipo')
            ->set('nuevoNombreCatalogo', 'Impresora rápida')
            ->call('guardarCatalogoRapido')->assertHasNoErrors()
            ->assertSet('datos.tipo_equipo', 'Impresora rápida')
            ->call('abrirModalCatalogo', 'marca')
            ->set('nuevoNombreCatalogo', 'Marca rápida')
            ->call('guardarCatalogoRapido')->assertHasNoErrors()
            ->assertSet('datos.marca', 'Marca rápida')
            ->call('abrirModalCatalogo', 'marca')
            ->set('nuevoNombreCatalogo', mb_strtolower($marcaExistente->nombre))
            ->call('guardarCatalogoRapido')->assertHasErrors('nuevoNombreCatalogo')
            ->set('vincularExistente', true)
            ->set('catalogoExistenteId', (string) $marcaExistente->id)
            ->call('guardarCatalogoRapido')->assertHasNoErrors()
            ->assertSet('datos.marca', $marcaExistente->nombre)
            ->call('abrirModalCatalogo', 'tipo_equipo')
            ->set('vincularExistente', true)
            ->set('catalogoExistenteId', (string) $tipoExistente->id)
            ->call('guardarCatalogoRapido')->assertHasNoErrors()
            ->assertSet('datos.tipo_equipo', $tipoExistente->nombre)
            ->call('abrirModalCatalogo', 'departamento')
            ->set('nuevoNombreCatalogo', 'Compras')
            ->set('nuevaSiglaDepartamento', 'cmp')
            ->call('guardarCatalogoRapido')->assertHasNoErrors()
            ->assertSet('datos.entregado_por', 'Ana Flores')
            ->assertSet('datos.numero_serie', 'SERIE-RAPIDA')
            ->call('guardarBorrador')->assertHasNoErrors();

        $departamento = Departamento::where('nombre', 'Compras')->sole();
        $this->assertSame('CMP', $departamento->sigla);
        $this->assertDatabaseHas('ingresos_taller', ['departamento_id' => $departamento->id, 'categoria_alta_id' => $categoria->id]);
        $this->assertSame([$categoria->id], TipoEquipo::where('nombre', 'Impresora rápida')->sole()->categorias()->get()->modelKeys());
        $this->assertSame([$categoria->id], Marca::where('nombre', 'Marca rápida')->sole()->categorias()->get()->modelKeys());
        $this->assertSame([$categoria->id], $tipoExistente->categorias()->get()->modelKeys());
        $this->assertSame([$categoria->id], $marcaExistente->categorias()->get()->modelKeys());
        $this->assertDatabaseHas('auditorias', ['modelo' => Departamento::class, 'registro_id' => $departamento->id, 'accion' => 'creacion', 'usuario_id' => $usuario->id]);
    }

    public function test_new_issuance_retry_reuses_the_folio_and_manual_identity(): void
    {
        $tecnico = $this->usuario('Técnico');
        $this->actingAs($tecnico);
        $servicio = app(RegistrarIngresoTaller::class);
        $datos = [...$this->datosAlta(), 'alta_inventario' => '0', 'numero_inventario' => null, 'numero_serie' => null];
        $token = 'd46a3dc7-eb32-43c3-afdf-d560da12ff3d';
        $primero = $servicio->guardar($tecnico, null, $token, 0, $datos, null, null, true);
        $reintento = $servicio->guardar($tecnico, null, $token, 0, $datos, null, null, true);

        $this->assertSame($primero->folio, $reintento->folio);
        $this->assertSame($primero->equipo_taller_id, $reintento->equipo_taller_id);
        $this->assertSame(1, $reintento->revision);
        $this->assertDatabaseCount('ingresos_taller', 1);
        $this->assertDatabaseCount('equipos_taller', 1);
        $auditoria = Auditoria::query()->where('modelo', IngresoTaller::class)->sole();
        $this->assertSame('creacion', $auditoria->accion);
        $this->assertSame($tecnico->id, $auditoria->usuario_id);
        $this->assertSame(array_keys(IngresoTaller::CAMPOS_HISTORIAL), array_keys($auditoria->valores_nuevos));
        $this->assertSame($primero->folio, $auditoria->valores_nuevos['folio']);
        $this->assertSame($primero->equipo_taller_id, $auditoria->valores_nuevos['equipo_taller_id']);
        $this->assertFalse($auditoria->valores_nuevos['autoriza_respaldo']);
    }

    public function test_inventory_selection_prefills_the_form_without_changing_snapshots_when_catalog_data_changes(): void
    {
        $usuario = $this->usuario('Técnico');
        $equipo = Equipo::factory()->create(['numero_inventario' => 'INV-555', 'modelo' => 'Modelo original']);
        $equipo->tipoEquipo->categorias()->attach($equipo->categoria_id);
        $equipo->marca->categorias()->attach($equipo->categoria_id);
        $categoriaOriginal = $equipo->categoria->nombre;
        $datos = $this->datos($equipo->departamento_id);
        unset($datos['tipo_equipo'], $datos['numero_inventario']);

        $formulario = Livewire::actingAs($usuario)->test(Formulario::class, ['enModal' => true])
            ->set('modoIdentificacion', 'registrar')
            ->set('datos', [...$datos, 'categoria_alta_id' => $equipo->categoria_id, 'tipo_equipo' => $equipo->tipoEquipo->nombre,
                'marca' => $equipo->marca->nombre, 'numero_inventario' => 'inv-555'])
            ->call('emitir')->assertHasErrors('datos.numero_inventario')
            ->set('modoIdentificacion', 'buscar')
            ->set('buscarEquipo', 'inv-555')->assertSee('INV-555')
            ->call('seleccionarEquipo', $equipo->id)
            ->assertSet('datos.categoria_alta_id', $equipo->categoria_id)
            ->assertSet('datos.numero_serie', $equipo->numero_serie)
            ->assertSet('datos.modelo', 'Modelo original')
            ->assertSet('datos.departamento_id', $equipo->departamento_id);
        foreach ($datos as $campo => $valor) {
            $formulario->set('datos.'.$campo, $valor);
        }
        $formulario->call('emitir')->assertHasNoErrors();
        $ingreso = IngresoTaller::query()->sole();
        $formulario->assertRedirect(route('taller.ingresos.ver', $ingreso));

        $equipo->update(['modelo' => 'Modelo modificado']);
        $equipo->categoria->update(['nombre' => 'Categoría de inventario renombrada']);
        $equipo->departamento->update(['nombre' => 'Departamento renombrado']);

        $this->login($usuario);
        $this->get(route('taller.ingresos.imprimir', $ingreso))->assertOk()->assertSee('Modelo original')
            ->assertSee($ingreso->departamento_nombre)->assertDontSee('Departamento renombrado')->assertDontSee('Modelo modificado');
        $this->assertSame($equipo->id, $ingreso->equipo_id);
        $this->assertSame($categoriaOriginal, $ingreso->categoria_nombre);
        $this->assertSame($equipo->numero_serie, $ingreso->numero_serie);
        $this->assertNull($ingreso->equipo_taller_id);
    }

    public function test_correcting_an_issued_record_changes_its_revision_and_refuses_a_stale_attachment(): void
    {
        $usuario = $this->usuario('Técnico');
        $motivo = str_repeat('Mantenimiento y revisión del sistema. ', 75).'Fin del informe.';
        $ingreso = IngresoTaller::factory()->emitido()->create(['motivo' => $motivo]);
        $sesionAnterior = Livewire::actingAs($usuario)->test(Formulario::class, ['ingreso' => $ingreso, 'enModal' => true]);
        $this->login($usuario);
        $this->get(route('taller.ingresos.imprimir', $ingreso))->assertOk()->assertSee($motivo)
            ->assertSee('Departamento de Informática')->assertSee('Firma de quien autoriza');

        Livewire::actingAs($usuario)->test(IngresosIndex::class)
            ->call('editarIngreso', $ingreso->id)->assertSee('Guardar cambios');
        Livewire::test(Formulario::class, ['ingreso' => $ingreso, 'enModal' => true, 'editar' => true])
            ->assertSee($ingreso->tipo_equipo.' (valor guardado)')
            ->set('datos.numero_serie', 'SERIE-CORREGIDA')
            ->call('emitir')->assertHasErrors('datos.categoria_alta_id')
            ->set('datos.numero_serie', null)
            ->set('datos.motivo', 'Instalación de programas')
            ->call('emitir')->assertHasNoErrors()
            ->assertNoRedirect()
            ->assertSee('Revisión 2')
            ->assertSee('Instalación de programas');
        $folio = $ingreso->folio;
        $ingreso->refresh();
        $this->assertSame($folio, $ingreso->folio);
        $this->assertSame(2, $ingreso->revision);
        $auditoria = Auditoria::query()->where('modelo', IngresoTaller::class)->sole();
        $this->assertSame(['motivo' => $motivo], $auditoria->valores_anteriores);
        $this->assertSame(['motivo' => 'Instalación de programas'], $auditoria->valores_nuevos);
        $this->get(route('taller.ingresos.imprimir', $ingreso))->assertOk()
            ->assertSee('Revisión 2')->assertSee('Instalación de programas')->assertDontSee('Fin del informe.');

        Storage::fake(RegistrarIngresoTaller::DISCO_FIRMAS);
        $sesionAnterior->set('archivo', $this->pdf())->set('confirmarFirma', true)
            ->call('adjuntarFirma')->assertHasErrors('ingreso');
        $this->assertFalse($ingreso->refresh()->firmado());
        $this->assertSame([], Storage::disk(RegistrarIngresoTaller::DISCO_FIRMAS)->allFiles('taller'));
    }

    public function test_signed_copy_is_validated_stored_privately_and_downloadable(): void
    {
        $disco = Storage::fake(RegistrarIngresoTaller::DISCO_FIRMAS);
        $usuario = $this->usuario('Técnico');
        $ingreso = IngresoTaller::factory()->emitido()->create();
        $this->login($usuario);
        $this->get(route('taller.ingresos.firmado', $ingreso))->assertNotFound();

        Livewire::actingAs($usuario)->test(Formulario::class, ['ingreso' => $ingreso, 'enModal' => true])
            ->assertSeeHtmlInOrder([
                'Detalle de ingreso', 'Equipo recibido', 'Hoja de ingreso pendiente de firma', 'wire:submit="adjuntarFirma"',
                'Una vez que guardes la hoja firmada, ya no podrás editar este ingreso.', 'id="archivo-firmado"',
                'Información de recepción', 'Características del equipo', 'Motivo del ingreso',
                'Autorizaciones', 'Historial técnico del equipo', 'Imprimir hoja',
            ])
            ->assertDontSeeHtml('role="tablist"')
            ->assertDontSee('Continuar atención')
            ->call('adjuntarFirma')->assertHasErrors(['archivo', 'confirmarFirma'])
            ->set('archivo', UploadedFile::fake()->createWithContent('hoja.txt', 'No es una hoja PDF'))
            ->set('confirmarFirma', true)->call('adjuntarFirma')->assertHasErrors('archivo')
            ->set('archivo', $this->pdf())->call('adjuntarFirma')->assertHasNoErrors()
            ->assertNoRedirect()
            ->assertSee('Hoja de ingreso firmada')
            ->assertSee('Descargar hoja firmada')
            ->assertDontSee('Adjuntar hoja firmada')
            ->assertDontSeeHtml('id="aviso-firma"');

        $ingreso->refresh();
        $this->assertSame('Firmado', $ingreso->estado());
        $disco->assertExists($ingreso->archivo_firmado);
        Storage::disk('public')->assertMissing($ingreso->archivo_firmado);
        $this->get(route('taller.ingresos.firmado', $ingreso))
            ->assertDownload($ingreso->folio.'-firmado.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('taller.ingresos.imprimir', $ingreso))->assertOk()->assertSee('Descargar hoja firmada');
        Livewire::actingAs($usuario)->test(Formulario::class, ['ingreso' => $ingreso, 'enModal' => true])
            ->call('corregir')->assertStatus(409);
        Livewire::test(IngresosIndex::class)
            ->assertDontSeeHtml('id="editar-ingreso-'.$ingreso->id.'"')
            ->call('editarIngreso', $ingreso->id)->assertStatus(409);
    }

    public function test_intake_history_shows_snapshots_only_to_workshop_roles(): void
    {
        $tecnico = $this->usuario('Técnico');
        $this->login($tecnico);
        Livewire::test(Formulario::class)
            ->set('datos.entregado_por', 'Entrega original')
            ->set('datos.observaciones', 'Accesorio registrado')
            ->call('guardarBorrador')->assertHasNoErrors();
        $borrador = IngresoTaller::query()->sole();
        Livewire::test(Formulario::class, ['ingreso' => $borrador, 'enModal' => true])
            ->set('datos.observaciones', '<b>Accesorio nuevo</b>')
            ->call('guardarBorrador')->assertHasNoErrors();
        [$creacion, $edicion] = Auditoria::query()->where('modelo', IngresoTaller::class)->orderBy('id')->get()->all();
        $fuente = HistorialMovimientosTable::FUENTE_INGRESOS;
        $referencia = 'Ingreso #'.$borrador->id;
        $exportacion = route('historial.movimientos.exportar', [
            'buscar' => $referencia, 'columns' => ['tipo', 'articulo', 'responsable'], 'format' => 'print',
        ]);

        Livewire::test(HistorialMovimientosIndex::class)
            ->set('buscar', $referencia)->set('filtroTipo', 'creacion_ingreso')
            ->assertSeeHtml("verDetalle('{$fuente}', {$creacion->id})")
            ->call('verDetalle', $fuente, $creacion->id)->assertSee('Datos del ingreso')
            ->assertSee('Entrega original')->assertSee('Accesorio registrado')->assertDontSee('Accesorio nuevo')
            ->call('cerrarDetalle')->set('filtroTipo', 'edicion_ingreso')
            ->call('verDetalle', $fuente, $edicion->id)->assertSee('Campos editados')->assertDontSee('Entrega original')
            ->assertSeeHtmlInOrder(['Observaciones', 'Anterior', 'Accesorio registrado', 'Nuevo', '&lt;b&gt;Accesorio nuevo&lt;/b&gt;'])
            ->assertDontSeeHtml('<b>Accesorio nuevo</b>');
        $this->get($exportacion)->assertOk()->assertSee($referencia);

        $lector = User::factory()->create(['activo' => true]);
        $lector->givePermissionTo(['historial.movimientos.ver', 'historial.movimientos.detalle', 'historial.movimientos.exportar']);
        $this->login($lector);
        Livewire::test(HistorialMovimientosIndex::class)
            ->set('buscar', $referencia)->assertDontSeeHtml("verDetalle('{$fuente}', {$creacion->id})")
            ->call('verDetalle', $fuente, $creacion->id)->assertForbidden();
        $this->get($exportacion)->assertOk()->assertDontSee('Creación de ingreso')->assertDontSee('Edición de ingreso');
    }

    public function test_existing_manual_history_can_be_linked_without_rewriting_the_documents(): void
    {
        $usuario = $this->usuario('Técnico');
        $equipo = Equipo::factory()->create(['numero_inventario' => 'INV-LINK-002']);
        $primero = IngresoTaller::factory()->emitido()->create(['marca' => 'Marca previa']);
        $segundo = IngresoTaller::factory()->emitido()->create(['equipo_taller_id' => $primero->equipo_taller_id]);
        $directo = IngresoTaller::factory()->emitido()->create([
            'equipo_taller_id' => null,
            'equipo_id' => $equipo->id,
            'numero_inventario' => $equipo->numero_inventario,
        ]);

        Livewire::actingAs($usuario)->test(Formulario::class, ['ingreso' => $segundo, 'enModal' => true])
            ->assertSee('Historial técnico del equipo')->assertSee($primero->folio)->assertDontSee($directo->folio)
            ->set('buscarVinculo', 'INV-LINK')->assertSee('INV-LINK-002')
            ->call('seleccionarVinculo', $equipo->id)->assertSee('Confirmar vínculo')
            ->call('vincularInventario')->assertHasNoErrors()->assertSee('Vinculado en Inventario')->assertSee($directo->folio);
        $this->assertSame($equipo->id, EquipoTaller::query()->sole()->equipo_id);
        $this->assertNull($primero->refresh()->numero_inventario);
        $this->assertSame('Marca previa', $primero->marca);

        Livewire::test(IngresosIndex::class)->set('buscar', 'INV-LINK-002')->assertSee($primero->folio)->assertSee($segundo->folio)
            ->set('buscar', $primero->folio)->assertSee($primero->folio)->assertDontSee($segundo->folio);
        Livewire::test(EquiposIndex::class)->call('verEquipo', $equipo->id)
            ->assertSee('Historial técnico')->assertSee($primero->folio)->assertSee($segundo->folio)->assertSee($directo->folio);
        $lector = User::factory()->create(['activo' => true]);
        $lector->givePermissionTo(['inventario.equipos.ver', 'inventario.equipos.detalle', 'inventario.equipos.historial']);
        Livewire::actingAs($lector)->test(EquiposIndex::class)->call('verEquipo', $equipo->id)
            ->assertDontSee('Historial técnico')->assertDontSee($primero->folio)->assertDontSee($segundo->folio);
    }

    public function test_an_existing_signed_intake_can_register_equipment_and_keep_its_signed_document_and_history(): void
    {
        $usuario = $this->usuario('Técnico');
        $datos = $this->datosAlta();
        $anterior = IngresoTaller::factory()->emitido()->create([
            'departamento_id' => $datos['departamento_id'],
            'tipo_equipo' => $datos['tipo_equipo'],
            'marca' => $datos['marca'],
            'modelo' => $datos['modelo'],
            'color' => $datos['color'],
            'observaciones' => $datos['observaciones'],
        ]);
        $otraVisita = IngresoTaller::factory()->emitido()->create(['equipo_taller_id' => $anterior->equipo_taller_id]);
        $disco = Storage::fake(RegistrarIngresoTaller::DISCO_FIRMAS);

        Livewire::actingAs($usuario)->test(Formulario::class, ['ingreso' => $anterior, 'enModal' => true])
            ->set('archivo', $this->pdf())->set('confirmarFirma', true)->call('adjuntarFirma')->assertHasNoErrors();
        $original = $anterior->refresh()->getAttributes();

        Livewire::test(Formulario::class, ['ingreso' => $anterior, 'enModal' => true])
            ->call('abrirAlta')
            ->assertSet('datosAlta.departamento_id', $datos['departamento_id'])
            ->assertSet('datosAlta.tipo_equipo', $datos['tipo_equipo'])
            ->assertSet('datosAlta.marca', $datos['marca'])
            ->assertSet('datosAlta.observaciones', $datos['observaciones'])
            ->set('datosAlta.categoria_alta_id', $datos['categoria_alta_id'])
            ->set('datosAlta.numero_inventario', $datos['numero_inventario'])
            ->set('datosAlta.numero_serie', $datos['numero_serie'])
            ->call('darDeAlta')->assertHasNoErrors()->assertNoRedirect();

        $equipo = Equipo::query()->sole();
        $this->assertSame($equipo->id, $anterior->equipoTaller->equipo_id);
        $this->assertSame($original, $anterior->refresh()->getAttributes());
        $disco->assertExists($anterior->archivo_firmado);
        Livewire::test(EquiposIndex::class)->call('verEquipo', $equipo->id)->assertSee($anterior->folio)->assertSee($otraVisita->folio);
    }

    private function usuario(string $rol): User
    {
        $usuario = User::factory()->create(['activo' => true]);
        $this->seed(PermissionSeeder::class);
        $usuario->assignRole(Role::findOrCreate($rol));

        return $usuario;
    }

    private function login(User $usuario): void
    {
        $this->actingAs($usuario)->withSession(['auth_window' => [
            'user_id' => $usuario->id,
            'expires_at' => now()->addHour()->timestamp,
            'password' => hash('sha256', $usuario->getAuthPassword()),
        ]]);
    }

    /** @return array<string, string|int|null> */
    private function datos(int $departamentoId): array
    {
        return [
            'fecha_ingreso' => '2026-11-27T09:45',
            'departamento_id' => $departamentoId,
            'entregado_por' => 'Ana Flores',
            'autorizado_por' => 'Ana Flores',
            'tipo_equipo' => 'Computadora',
            'numero_inventario' => null,
            'condicion_equipo' => 'Usado',
            'estado_fisico' => 'Bueno',
            'motivo' => 'Revisión del equipo',
            'autoriza_respaldo' => '0',
            'alta_inventario' => '0',
        ];
    }

    /** @return array<string, string|int|null> */
    private function datosAlta(): array
    {
        $categoria = Categoria::factory()->create(['aplica_a' => 'equipo', 'activo' => true]);
        $tipo = TipoEquipo::factory()->create();
        $marca = Marca::factory()->create();
        $tipo->categorias()->attach($categoria);
        $marca->categorias()->attach($categoria);

        return [
            ...$this->datos(Departamento::factory()->create()->id),
            'alta_inventario' => '1',
            'categoria_alta_id' => $categoria->id,
            'tipo_equipo' => $tipo->nombre,
            'marca' => $marca->nombre,
            'numero_inventario' => 'INV-ALTA-001',
            'numero_serie' => 'SERIE-ALTA-001',
            'modelo' => 'Modelo de prueba',
            'color' => 'Negro',
            'observaciones' => 'Incluye cargador.',
        ];
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('hoja.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
    }
}
