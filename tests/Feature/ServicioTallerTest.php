<?php

namespace Tests\Feature;

use App\Livewire\Historial\Movimientos\Index as HistorialMovimientosIndex;
use App\Livewire\Taller\Servicio\Index;
use App\Models\Auditoria;
use App\Models\Departamento;
use App\Models\Equipo;
use App\Models\IngresoTaller;
use App\Models\Marca;
use App\Models\ServicioTaller;
use App\Models\TipoEquipo;
use App\Models\User;
use App\Services\Movimientos\HistorialMovimientosTable;
use App\Services\Taller\ConfiguracionTaller;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServicioTallerTest extends TestCase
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

    public function test_emitted_intake_prefills_a_service_and_both_copies_print_the_saved_data(): void
    {
        $tecnico = $this->iniciarSesionTecnico();
        $configuracion = app(ConfiguracionTaller::class);
        $logo = UploadedFile::fake()->image('logo-original.png', 60, 40);
        $configuracion->guardar(['Encabezado de servicio original'], $logo, 'María López');
        $tecnicoRecepcion = User::factory()->create(['name' => 'Técnico de recepción', 'activo' => true]);
        $tecnicoRecepcion->assignRole('Técnico');
        $ingreso = IngresoTaller::factory()->emitido()->create([
            'departamento_nombre' => 'Catastro', 'entregado_por' => 'Ana López', 'marca' => 'Brother',
            'modelo' => 'MFC-L2710DW', 'numero_inventario' => '411010', 'numero_serie' => 'SER-05218',
            'motivo' => 'La impresora deja franjas.', 'tecnico_id' => $tecnicoRecepcion->id,
        ]);

        $this->get(route('taller.servicio.index', ['ingreso' => $ingreso->id]))->assertOk()
            ->assertSee('Datos precargados del ingreso')->assertSee($ingreso->folio);
        Livewire::actingAs($tecnico)->test(Index::class)->call('nuevaHoja')
            ->set('buscarReferencia', $ingreso->folio)->assertSee('Ingreso '.$ingreso->folio)
            ->call('seleccionarIngreso', $ingreso->id)
            ->assertSeeHtml('id="servicio-marca" type="text" readonly')
            ->assertSeeHtml('id="servicio-descripcion_equipo" readonly')
            ->assertDontSee('Agregar marca')->assertDontSee('Agregar tipo de aparato')
            ->assertSet('datos.departamento', 'Catastro')->assertSet('datos.usuario', 'Ana López')
            ->assertSet('datos.modelo', 'MFC-L2710DW')->assertSet('datos.numero_serie', 'SER-05218')
            ->assertSet('datos.falla_reportada', 'La impresora deja franjas.')
            ->assertSet('tecnicoId', (string) $tecnicoRecepcion->id)
            ->set('datos.marca', 'Marca alterada')->set('datos.numero_serie', 'Serie alterada')
            ->assertDontSee('Marca alterada')->assertDontSee('Serie alterada')
            ->set('datos.entrega_en', '2026-12-07T15:30')->set('datos.trabajo_realizado', 'Se limpió el rodillo.')
            ->call('guardar')->assertHasNoErrors()->assertDispatched('toast', type: 'success', message: 'Hoja 000001 registrada.');

        $hoja = ServicioTaller::sole();
        $this->assertSame($ingreso->id, $hoja->ingreso_id);
        $this->assertSame('Técnico de recepción', $hoja->tecnico_asignado);
        $this->assertSame('Brother', $hoja->marca);
        $this->assertSame('SER-05218', $hoja->numero_serie);
        $ingreso->update(['marca' => 'Marca corregida después']);
        $configuracion->guardar(['Encabezado actualizado'], UploadedFile::fake()->image('logo-nuevo.png', 40, 20), 'Carlos Ruiz');
        $response = $this->get(route('taller.servicio.imprimir', $hoja))->assertOk()
            ->assertSeeInOrder(['Copia de Informática', 'Se limpió el rodillo.', 'Copia del departamento de origen', 'Se limpió el rodillo.'])
            ->assertSee('Encabezado de servicio original')->assertSee('María López')
            ->assertSee('data:image/png;base64,'.base64_encode($logo->get()), false)
            ->assertDontSee('Encabezado actualizado')->assertDontSee('Carlos Ruiz')
            ->assertSee('Firma y sello de quien recibe')->assertSee('Firma del jefe de Informática')
            ->assertSee('07/12/2026')->assertSee('15:30')->assertDontSee('Marca corregida después');
        $this->assertSame(2, substr_count($response->getContent(), '<strong>000001</strong>'));
    }

    public function test_rechaza_una_recepcion_anterior_a_la_entrega(): void
    {
        Livewire::actingAs($this->iniciarSesionTecnico())->test(Index::class)->call('nuevaHoja')
            ->set('datos.entrega_en', '2026-12-07T15:30')
            ->set('datos.recepcion_en', '2026-12-07T15:29')
            ->call('guardar')->assertHasErrors(['datos.recepcion_en' => 'after_or_equal']);

        $this->assertDatabaseCount('servicios_taller', 0);
    }

    public function test_manual_service_uses_its_own_numbering_and_does_not_need_an_intake(): void
    {
        $tecnico = $this->iniciarSesionTecnico();
        $tecnicoAsignado = User::factory()->create(['name' => 'Ana Ruiz', 'activo' => true]);
        $tecnicoAsignado->assignRole('Técnico');
        $tecnicoInactivo = User::factory()->create(['name' => 'Técnico inactivo', 'activo' => false]);
        $tecnicoInactivo->assignRole('Técnico');
        ServicioTaller::factory()->create();
        $ingresos = IngresoTaller::factory()->count(3)->emitido()->create(['marca' => 'Marca del ingreso']);

        Livewire::actingAs($tecnico)->test(Index::class)->call('nuevaHoja')
            ->call('guardar')->assertHasErrors(['datos.departamento', 'datos.entrega_en', 'datos.trabajo_realizado'])
            ->call('seleccionarIngreso', $ingresos->first()->id)->call('quitarIngreso')
            ->assertSeeHtml('<select id="servicio-marca"')->assertSeeHtml('<select id="servicio-tipo_aparato"')
            ->assertSeeHtml('<select id="servicio-departamento"')->assertSeeHtml('<select id="servicio-tecnico_asignado"')
            ->assertDontSee('Técnico inactivo')
            ->call('abrirModalCatalogo', 'marca')->set('nuevoNombreCatalogo', 'Marca manual')
            ->call('guardarCatalogoRapido')->assertSet('datos.marca', 'Marca manual')
            ->call('abrirModalCatalogo', 'tipo_equipo')->set('nuevoNombreCatalogo', 'Impresora térmica')
            ->call('guardarCatalogoRapido')->assertSet('datos.tipo_aparato', 'Impresora térmica')
            ->call('abrirModalCatalogo', 'departamento')->set('nuevoNombreCatalogo', 'Tesorería')->set('nuevaSiglaDepartamento', 'tes')
            ->call('guardarCatalogoRapido')->assertSet('datos.departamento', 'Tesorería')
            ->set('datos.usuario', 'Luis Soto')
            ->set('datos.entrega_en', '2026-12-07T09:00')->set('datos.trabajo_realizado', 'Se configuró el correo institucional.')
            ->set('tecnicoId', (string) $tecnicoInactivo->id)->call('guardar')->assertHasErrors(['tecnicoId' => 'in'])
            ->set('tecnicoId', (string) $tecnicoAsignado->id)
            ->call('guardar')->assertHasNoErrors()->assertDispatched('toast', type: 'success', message: 'Hoja 000002 registrada.')
            ->set('buscar', '000002')->assertViewHas('servicios', fn ($hojas): bool => $hojas->total() === 1);

        $hoja = ServicioTaller::query()->latest('id')->firstOrFail();
        $this->assertNull($hoja->ingreso_id);
        $this->assertSame('Marca manual', $hoja->marca);
        $this->assertSame('Impresora térmica', $hoja->tipo_aparato);
        $this->assertSame('Tesorería', $hoja->departamento);
        $this->assertSame('Ana Ruiz', $hoja->tecnico_asignado);
        $this->assertDatabaseHas(Marca::class, ['nombre' => 'Marca manual', 'activo' => true]);
        $this->assertDatabaseHas(TipoEquipo::class, ['nombre' => 'Impresora térmica', 'activo' => true]);
        $this->assertDatabaseHas(Departamento::class, ['nombre' => 'Tesorería', 'sigla' => 'TES', 'activo' => true]);
        $this->assertSame('000002', $hoja->folio());
        $this->assertDatabaseCount('ingresos_taller', 3);
    }

    public function test_service_history_shows_the_original_data_and_only_the_edited_fields(): void
    {
        $tecnico = $this->iniciarSesionTecnico();
        $ingreso = IngresoTaller::factory()->emitido()->create([
            'marca' => 'Marca de recepción', 'tecnico_id' => $tecnico->id, 'entregado_por' => 'Usuario solicitante inicial',
        ]);

        Livewire::test(Index::class)->call('crearDesdeIngreso', $ingreso->id)
            ->set('datos.entrega_en', '2026-12-07T15:30')->set('datos.trabajo_realizado', 'Trabajo inicial')
            ->call('guardar')->assertHasNoErrors();
        $hoja = ServicioTaller::query()->sole();
        $ingreso->update(['marca' => 'Marca corregida en ingreso']);
        Livewire::test(Index::class)
            ->assertSeeHtml('aria-label="Editar hoja '.$hoja->folio().'"')
            ->call('editarHoja', $hoja->id)->assertSee('Guardar cambios')
            ->assertSet('datos.trabajo_realizado', 'Trabajo inicial')
            ->assertSet('datos.marca', 'Marca de recepción')
            ->set('datos.trabajo_realizado', '')->call('guardar')->assertHasErrors('datos.trabajo_realizado')
            ->set('datos.trabajo_realizado', 'Trabajo corregido')
            ->set('datos.marca', 'Marca alterada desde el formulario')
            ->call('guardar')->assertHasNoErrors()->assertDispatched('toast', type: 'success', message: 'Cambios guardados en la hoja '.$hoja->folio().'.');

        $hoja->refresh();
        $this->assertSame($ingreso->id, $hoja->ingreso_id);
        $this->assertSame('Marca de recepción', $hoja->marca);
        $this->assertSame('Trabajo corregido', $hoja->trabajo_realizado);
        $this->assertDatabaseCount('servicios_taller', 1);
        $auditorias = Auditoria::query()->where('modelo', ServicioTaller::class)->orderBy('id')->get();
        $this->assertCount(2, $auditorias);
        [$creacion, $edicion] = $auditorias->all();
        $this->assertSame('creacion', $creacion->accion);
        $this->assertSame(array_keys(ServicioTaller::CAMPOS_HISTORIAL), array_keys($creacion->valores_nuevos));
        $this->assertSame('Trabajo inicial', $creacion->valores_nuevos['trabajo_realizado']);
        $this->assertNull($creacion->valores_nuevos['recepcion_en']);
        $this->assertSame('actualizacion', $edicion->accion);
        $this->assertSame($tecnico->id, $edicion->usuario_id);
        $this->assertSame(['trabajo_realizado' => 'Trabajo inicial'], $edicion->valores_anteriores);
        $this->assertSame(['trabajo_realizado' => 'Trabajo corregido'], $edicion->valores_nuevos);

        $fuente = HistorialMovimientosTable::FUENTE_SERVICIOS;
        Livewire::test(HistorialMovimientosIndex::class)->set('buscar', $hoja->folio())
            ->set('filtroTipo', 'creacion_servicio')->assertSeeHtml("verDetalle('{$fuente}', {$creacion->id})")
            ->call('verDetalle', $fuente, $creacion->id)->assertSee('Datos de la hoja')
            ->assertSee('Usuario solicitante inicial')->assertSee('Trabajo inicial')->assertDontSee('Trabajo corregido')
            ->call('cerrarDetalle')->set('filtroTipo', 'edicion_servicio')
            ->call('verDetalle', $fuente, $edicion->id)
            ->assertSeeHtmlInOrder(['Campos editados', 'Trabajo realizado', 'Anterior', 'Trabajo inicial', 'Nuevo', 'Trabajo corregido'])
            ->assertDontSee('Usuario solicitante inicial');
        $exportar = route('historial.movimientos.exportar', [
            'buscar' => $hoja->folio(), 'filtroArticuloTipo' => 'servicio_taller', 'columns' => ['tipo', 'articulo'], 'format' => 'print',
        ]);
        $this->get($exportar)->assertOk()->assertSee('Creación de servicio')->assertSee('Edición de servicio');

        $lector = User::factory()->create(['activo' => true]);
        $lector->givePermissionTo(['historial.movimientos.ver', 'historial.movimientos.detalle', 'historial.movimientos.exportar']);
        $this->iniciarSesion($lector);
        Livewire::test(HistorialMovimientosIndex::class)->set('buscar', $hoja->folio())
            ->assertDontSeeHtml("verDetalle('{$fuente}', {$edicion->id})")
            ->call('verDetalle', $fuente, $edicion->id)->assertForbidden();
        $this->get($exportar)->assertOk()->assertDontSee('Creación de servicio')->assertDontSee('Edición de servicio');
    }

    public function test_independent_service_edit_preserves_historical_values_and_rejects_stale_changes(): void
    {
        $this->iniciarSesionTecnico();
        $hoja = ServicioTaller::factory()->create([
            'departamento' => 'Departamento histórico', 'tecnico_asignado' => 'Técnico histórico', 'marca' => 'Marca histórica',
            'entrega_en' => '2026-12-07 15:30:59', 'trabajo_realizado' => 'Trabajo original', 'descripcion_equipo' => '',
        ]);
        $edicionAnterior = Livewire::test(Index::class)->call('editarHoja', $hoja->id);

        Livewire::test(Index::class)->call('editarHoja', $hoja->id)
            ->assertSee('Técnico histórico')->assertSet('datos.marca', 'Marca histórica')
            ->call('guardar')->assertHasNoErrors();
        $this->assertDatabaseEmpty('auditorias');

        Livewire::test(Index::class)->call('editarHoja', $hoja->id)
            ->set('datos.trabajo_realizado', 'Trabajo actualizado')->call('guardar')->assertHasNoErrors();
        $edicionAnterior->set('datos.trabajo_realizado', 'Trabajo obsoleto')
            ->call('guardar')->assertHasErrors('servicio');

        $hoja->refresh();
        $this->assertSame('2026-12-07 15:30:59', $hoja->getRawOriginal('entrega_en'));
        $this->assertSame('Trabajo actualizado', $hoja->trabajo_realizado);
        $this->assertSame(['trabajo_realizado' => 'Trabajo actualizado'], Auditoria::query()->sole()->valores_nuevos);
    }

    public function test_inventory_equipment_prefills_a_service_without_an_intake_and_protects_its_data(): void
    {
        $tecnico = $this->iniciarSesionTecnico();
        $departamentoEquipo = Departamento::factory()->create(['nombre' => 'Catastro']);
        $departamentoEntrega = Departamento::factory()->create(['nombre' => 'Tesorería']);
        $tipo = TipoEquipo::factory()->create(['nombre' => 'Impresora']);
        $marca = Marca::factory()->create(['nombre' => 'Epson']);
        $equipo = Equipo::factory()->for($departamentoEquipo)->for($tipo, 'tipoEquipo')->for($marca)->create([
            'numero_inventario' => 'INV-421518', 'numero_serie' => 'SER-544', 'modelo' => 'L3250',
            'color' => 'Negro', 'observaciones' => 'Incluye bandeja adicional.',
        ]);

        $formulario = Livewire::actingAs($tecnico)->test(Index::class)->call('nuevaHoja')
            ->set('buscarReferencia', '421518')->assertSee('Inventario INV-421518')
            ->call('seleccionarEquipoInventario', $equipo->id)
            ->assertSeeHtml('id="servicio-tipo_aparato" type="text" readonly')
            ->assertSeeHtml('id="servicio-numero_inventario" type="text" readonly')
            ->assertSeeHtml('id="servicio-descripcion_equipo" readonly')
            ->assertSee('Datos precargados del inventario tecnológico')
            ->assertSet('datos.departamento', 'Catastro')
            ->assertSet('datos.descripcion_equipo', 'Negro · Incluye bandeja adicional.')
            ->set('datos.numero_serie', 'ALTERADO')->assertDontSee('ALTERADO')
            ->set('datos.departamento', $departamentoEntrega->nombre)->set('datos.usuario', 'Ana López')
            ->set('datos.entrega_en', '2026-12-07T15:30')->set('datos.trabajo_realizado', 'Se limpió el rodillo.')
            ->call('guardar')->assertHasNoErrors()->assertDispatched('toast', type: 'success', message: 'Hoja 000001 registrada.');

        $this->assertDatabaseHas(ServicioTaller::class, [
            'ingreso_id' => null, 'departamento' => 'Tesorería', 'tipo_aparato' => 'Impresora', 'marca' => 'Epson',
            'modelo' => 'L3250', 'numero_inventario' => 'INV-421518', 'numero_serie' => 'SER-544',
            'descripcion_equipo' => 'Negro · Incluye bandeja adicional.',
        ]);
        $this->assertDatabaseCount('ingresos_taller', 0);

        $formulario->call('nuevaHoja')
            ->call('seleccionarEquipoInventario', $equipo->id)->call('quitarEquipoInventario')
            ->assertSet('datos.numero_inventario', null)
            ->assertSeeHtml('<select id="servicio-marca"')
            ->call('seleccionarEquipoInventario', $equipo->id)
            ->set('datos.usuario', 'Ana López')->set('datos.entrega_en', '2026-12-07T16:00')
            ->set('datos.trabajo_realizado', 'Se reemplazó la bandeja.')
            ->call('guardar')->assertHasNoErrors()->assertDispatched('toast', type: 'success', message: 'Hoja 000002 registrada.');
        $this->assertDatabaseCount('servicios_taller', 2);
    }

    public function test_manual_identifiers_are_checked_on_blur_and_again_when_saving(): void
    {
        $tecnico = $this->iniciarSesionTecnico();
        $departamento = Departamento::factory()->create(['nombre' => 'Tesorería']);
        Equipo::factory()->create(['numero_inventario' => 'INV-100', 'numero_serie' => 'SER-100']);
        Equipo::factory()->create(['numero_inventario' => 'INV-200', 'numero_serie' => 'SER-200']);
        $datos = [
            'departamento' => $departamento->nombre, 'usuario' => 'Luis Soto',
            'entrega_en' => '2026-12-07T09:00', 'trabajo_realizado' => 'Se configuró el correo.',
        ];

        Livewire::actingAs($tecnico)->test(Index::class)->call('nuevaHoja')
            ->set('buscarReferencia', 'INV-300')->assertSee('Puedes capturar los datos del equipo')
            ->set('datos.numero_inventario', ' inv-100 ')->assertHasErrors('datos.numero_inventario')
            ->assertSee('Este equipo ya existe. Selecciónalo en la búsqueda con el número de inventario INV-100.')
            ->set('datos.numero_inventario', 'INV-300')->assertHasNoErrors('datos.numero_inventario')
            ->set('datos.numero_serie', ' ser-200 ')->assertHasErrors('datos.numero_serie')
            ->assertSee('Este equipo ya existe. Selecciónalo en la búsqueda con el número de inventario INV-200.')
            ->set('datos.numero_serie', 'SER-300')->assertHasNoErrors('datos.numero_serie');

        $formulario = Livewire::actingAs($tecnico)->test(Index::class)->call('nuevaHoja')
            ->set('datos', [...$datos, 'numero_inventario' => ' inv-100 ', 'numero_serie' => 'SER-300'])
            ->call('guardar')->assertHasErrors('datos.numero_inventario')->assertHasNoErrors('datos.numero_serie')
            ->set('datos', [...$datos, 'numero_inventario' => 'INV-300', 'numero_serie' => ' ser-200 '])
            ->call('guardar')->assertHasErrors('datos.numero_serie')->assertHasNoErrors('datos.numero_inventario')
            ->set('datos', [...$datos, 'numero_inventario' => ' inv-100 ', 'numero_serie' => ' ser-200 '])
            ->call('guardar')->assertHasErrors(['datos.numero_inventario', 'datos.numero_serie']);

        $this->assertDatabaseCount('servicios_taller', 0);

        $formulario->set('datos', [...$datos, 'numero_inventario' => 'INV-300', 'numero_serie' => 'SER-300'])
            ->call('guardar')->assertHasNoErrors();
        $this->assertDatabaseHas(ServicioTaller::class, ['numero_inventario' => 'INV-300', 'numero_serie' => 'SER-300']);
        $this->assertDatabaseCount('equipos', 2);
    }

    public function test_workshop_permission_and_emitted_intake_are_required_for_linking(): void
    {
        $this->get(route('taller.servicio.index'))->assertRedirect(route('login'));
        $usuario = User::factory()->create(['activo' => true]);
        $this->iniciarSesion($usuario);
        $this->get(route('taller.servicio.index'))->assertForbidden();
        $this->get(route('taller.servicio.imprimir', ServicioTaller::factory()->create()))->assertForbidden();

        $this->iniciarSesionTecnico();
        $borrador = IngresoTaller::factory()->create();
        $this->get(route('taller.servicio.index', ['ingreso' => $borrador->id]))->assertNotFound();
    }

    public function test_an_emitted_intake_becomes_completed_and_another_form_opens_the_existing_sheet(): void
    {
        $tecnico = $this->iniciarSesionTecnico();
        $ingreso = IngresoTaller::factory()->emitido()->create(['entregado_por' => 'Ana López']);
        IngresoTaller::factory()->create(['entregado_por' => 'Persona en borrador']);
        $folio = $ingreso->folio;

        $primeraHoja = Livewire::actingAs($tecnico)->test(Index::class)
            ->assertSee('Estado del servicio')->assertSee('Ingreso '.$folio)->assertDontSee('Persona en borrador')
            ->assertSeeHtml('aria-label="Crear hoja de servicio para '.$folio.'"')
            ->assertViewHas('servicios', fn ($filas): bool => $filas->total() === 1 && $filas->first()->estado === 'pendiente')
            ->set('buscar', $folio)->call('crearDesdeIngreso', $ingreso->id)
            ->assertSet('datos.usuario', 'Ana López');

        $segundaHoja = Livewire::actingAs($tecnico)->test(Index::class)->call('nuevaHoja')
            ->set('buscarReferencia', $folio)->call('seleccionarIngreso', $ingreso->id);

        $primeraHoja->set('datos.entrega_en', '2026-12-08T15:30')->set('datos.trabajo_realizado', 'Se revisó el equipo.')
            ->call('guardar')->assertHasNoErrors()->assertDispatched('toast', type: 'success', message: 'Hoja 000001 registrada.')
            ->assertSeeHtml('aria-label="Ver e imprimir hoja 000001"')
            ->assertViewHas('servicios', fn ($filas): bool => $filas->total() === 1 && $filas->first()->estado === 'completado');

        $hoja = ServicioTaller::sole();
        $segundaHoja->call('guardar')->assertSet('token', null)
            ->assertDispatched('toast', type: 'info', message: 'La hoja '.$hoja->folio().' ya estaba registrada.')->assertSee('Ver e imprimir copias')
            ->assertSee(route('taller.servicio.imprimir', $hoja))
            ->call('nuevaHoja')->set('buscarReferencia', $folio)
            ->assertDontSeeHtml('wire:click="seleccionarIngreso('.$ingreso->id.')"');

        $this->get(route('taller.servicio.index', ['ingreso' => $ingreso->id]))
            ->assertOk()->assertSee('La hoja '.$hoja->folio().' ya estaba registrada.');
        $this->get(route('taller.ingresos.index', ['ingreso' => $ingreso->id]))
            ->assertOk()->assertSee('Ver e imprimir hoja de servicio')->assertSee(route('taller.servicio.imprimir', $hoja));
        $this->assertDatabaseCount('servicios_taller', 1);

        $this->expectException(UniqueConstraintViolationException::class);
        ServicioTaller::factory()->create(['ingreso_id' => $ingreso->id]);
    }

    public function test_status_filters_and_exports_include_pending_intakes_and_independent_sheets(): void
    {
        $tecnico = $this->iniciarSesionTecnico();
        $ingreso = IngresoTaller::factory()->emitido()->create(['departamento_nombre' => 'Archivo']);
        $hoja = ServicioTaller::factory()->create(['departamento' => 'Catastro']);

        Livewire::actingAs($tecnico)->test(Index::class)
            ->call('sortBy', 'estado')
            ->assertViewHas('servicios', fn ($filas): bool => $filas->pluck('estado')->all() === ['completado', 'pendiente'])
            ->call('sortBy', 'estado')
            ->assertViewHas('servicios', fn ($filas): bool => $filas->pluck('estado')->all() === ['pendiente', 'completado'])
            ->set('estado', 'pendiente')->set('departamento', 'Archivo')
            ->assertSee('Quitar filtro Estado del servicio: Pendiente de servicio')
            ->assertViewHas('servicios', fn ($filas): bool => $filas->total() === 1 && $filas->first()->folio_ingreso === $ingreso->folio)
            ->call('removeFilter', 'departamento')->set('estado', 'completado')
            ->assertViewHas('servicios', fn ($filas): bool => $filas->total() === 1 && $filas->first()->servicio_id === $hoja->id);

        $parametros = ['columns' => ['folio', 'estado'], 'sortColumn' => 'estado', 'sortDirection' => 'desc'];
        $this->get(route('taller.servicio.exportar', [...$parametros, 'format' => 'print']))->assertOk()
            ->assertSeeInOrder(['Ingreso '.$ingreso->folio, 'Pendiente de servicio', $hoja->folio(), 'Completado']);
        $csv = $this->get(route('taller.servicio.exportar', [...$parametros, 'estado' => 'pendiente', 'format' => 'csv']))
            ->assertDownload()->streamedContent();
        $this->assertStringContainsString('Ingreso '.$ingreso->folio, $csv);
        $this->assertStringContainsString('Pendiente de servicio', $csv);
        $this->assertStringNotContainsString('Completado', $csv);
    }

    public function test_toolbar_filters_sorts_and_exports_all_matching_service_sheets(): void
    {
        $tecnico = $this->iniciarSesionTecnico();
        foreach (range(1, 13) as $numero) {
            ServicioTaller::factory()->create([
                'registrado_por' => $tecnico->id, 'departamento' => 'Catastro', 'tecnico_asignado' => 'Ana Ruiz',
                'usuario' => sprintf('Persona %02d', $numero), 'entrega_en' => '2026-12-07 23:59:59',
            ]);
        }
        ServicioTaller::factory()->create(['departamento' => 'Tesorería', 'usuario' => 'Persona fuera del filtro']);

        Livewire::actingAs($tecnico)->test(Index::class)
            ->assertSee('Filtros')->assertSee('Columnas')->assertSee('Exportar')->assertSee('Ordenar por Usuario')
            ->set('buscar', 'Persona')->set('departamento', 'Catastro')->set('tecnico', 'Ana Ruiz')
            ->set('desde', '2026-12-07')->set('hasta', '2026-12-07')
            ->call('sortBy', 'usuario')->assertSee('Mostrando 12 de 13 registros')
            ->assertSee('Persona 01')->assertDontSee('Persona 13')
            ->call('sortBy', 'usuario')->assertSee('Persona 13')->assertDontSee('Persona 01')
            ->call('setVisibleColumns', ['folio', 'usuario'])->assertSet('visibleColumns', ['folio', 'usuario'])
            ->assertSee('Quitar filtro Técnico asignado: Ana Ruiz')
            ->set('hasta', '2026-12-06')->assertSee('La fecha final debe ser igual o posterior a la fecha inicial.');

        $params = ['columns' => ['folio', 'usuario'], 'buscar' => 'Persona', 'departamento' => 'Catastro',
            'tecnico' => 'Ana Ruiz', 'desde' => '2026-12-07', 'hasta' => '2026-12-07',
            'sortColumn' => 'usuario', 'sortDirection' => 'desc'];
        $this->get(route('taller.servicio.exportar', [...$params, 'format' => 'print']))->assertOk()
            ->assertSeeInOrder(['Persona 13', 'Persona 01'])->assertDontSee('Persona fuera del filtro')->assertDontSee('Ana Ruiz');
        $csv = $this->get(route('taller.servicio.exportar', [...$params, 'format' => 'csv']))->assertDownload()->streamedContent();
        $lineas = preg_split('/\r?\n/', trim($csv));
        $this->assertCount(17, $lineas);
        $this->assertSame('Municipalidad de La Ceiba', str_getcsv($lineas[1], ',', '"', '')[0]);
        $xlsx = $this->get(route('taller.servicio.exportar', [...$params, 'format' => 'xlsx']))->assertDownload()->streamedContent();
        $this->assertStringStartsWith("PK\x03\x04", $xlsx);
        $this->getJson(route('taller.servicio.exportar', [...$params, 'sortColumn' => 'token']))
            ->assertUnprocessable()->assertJsonValidationErrors('sortColumn');
    }

    private function iniciarSesionTecnico(): User
    {
        $usuario = User::factory()->create(['activo' => true]);
        $this->seed(PermissionSeeder::class);
        $usuario->assignRole(Role::findOrCreate('Técnico'));
        $this->iniciarSesion($usuario);

        return $usuario;
    }

    private function iniciarSesion(User $usuario): void
    {
        $this->actingAs($usuario)->withSession(['auth_window' => [
            'user_id' => $usuario->id,
            'expires_at' => now()->addHour()->timestamp,
            'password' => hash('sha256', $usuario->getAuthPassword()),
        ]]);
    }
}
