<?php

namespace Tests\Feature;

use App\Livewire\Historial\Movimientos\Index as HistorialMovimientosIndex;
use App\Livewire\Taller\Diagnostico\Index;
use App\Models\Auditoria;
use App\Models\DiagnosticoTaller;
use App\Models\Equipo;
use App\Models\IngresoTaller;
use App\Models\ServicioTaller;
use App\Models\User;
use App\Services\Movimientos\HistorialMovimientosTable;
use App\Services\Taller\ConfiguracionTaller;
use App\Services\Taller\EncabezadosEmitidos;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DiagnosticoTallerTest extends TestCase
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

    public function test_only_equipment_with_a_service_sheet_is_listed_and_diagnosis_is_optional(): void
    {
        $tecnico = $this->tecnico();
        $this->iniciarSesion($tecnico);
        IngresoTaller::factory()->emitido()->create(['tipo_equipo' => 'Equipo sin hoja']);
        $primera = ServicioTaller::factory()->create(['tipo_aparato' => 'Impresora']);
        $segunda = ServicioTaller::factory()->create(['tipo_aparato' => 'Computadora']);

        $this->get(route('taller.diagnostico.index'))->assertOk()
            ->assertSee('Diagnóstico técnico')->assertSeeInOrder(['diagnostico-hoja-'.$segunda->id, 'diagnostico-hoja-'.$primera->id])
            ->assertDontSee('Equipo sin hoja')->assertSee('Sin diagnóstico');
        $this->get(route('taller.diagnostico.imprimir', $primera))->assertNotFound();

        Livewire::test(Index::class)->set('buscar', $segunda->folio())
            ->assertViewHas('servicios', fn ($rows): bool => $rows->pluck('id')->all() === [$segunda->id])
            ->set('buscar', '')->call('sortBy', 'id')
            ->assertViewHas('servicios', fn ($rows): bool => $rows->pluck('id')->all() === [$primera->id, $segunda->id]);
        $this->assertDatabaseCount(DiagnosticoTaller::class, 0);
    }

    public function test_toolbar_combines_search_filters_and_visible_columns(): void
    {
        $tecnico = $this->tecnico();
        $this->iniciarSesion($tecnico);
        $ingreso = IngresoTaller::factory()->emitido()->create();
        $datos = [
            'tipo_aparato' => 'Impresora', 'marca' => 'Epson', 'modelo' => 'L3250',
            'departamento' => 'Ingeniería', 'tecnico_asignado' => 'Ana Ruiz', 'registrado_por' => $tecnico->id,
        ];
        $sinDiagnostico = ServicioTaller::factory()->create([
            ...$datos, 'ingreso_id' => $ingreso->id, 'numero_inventario' => 'INV-0041', 'numero_serie' => 'EQ-102',
            'entrega_en' => '2026-11-20 00:00:00',
        ]);
        $registrado = ServicioTaller::factory()->create([...$datos, 'entrega_en' => '2026-11-20 23:59:59']);
        DiagnosticoTaller::factory()->create(['servicio_id' => $registrado->id]);
        ServicioTaller::factory()->create([...$datos, 'entrega_en' => '2026-11-21 00:00:00']);
        ServicioTaller::factory()->create([...$datos, 'departamento' => 'Tesorería', 'entrega_en' => '2026-11-20 09:00:00']);
        ServicioTaller::factory()->create([...$datos, 'tecnico_asignado' => 'Luis Soto', 'entrega_en' => '2026-11-20 09:00:00']);
        ServicioTaller::factory()->create([...$datos, 'tipo_aparato' => 'Escáner', 'entrega_en' => '2026-11-20 09:00:00']);
        ServicioTaller::factory()->create([...$datos, 'modelo' => 'L4260', 'entrega_en' => '2026-11-20 09:00:00']);

        Livewire::test(Index::class)
            ->assertSeeHtml('aria-controls="diagnosticos-taller-filters"')
            ->assertSeeHtml('aria-controls="diagnosticos-taller-columns"')
            ->assertSeeHtml('aria-controls="diagnosticos-taller-export"')
            ->assertSeeHtml('aria-label="Desde (fecha de entrega)"')
            ->set('buscar', $ingreso->folio.' INV-0041 EQ-102')
            ->assertViewHas('servicios', fn ($rows): bool => $rows->pluck('id')->all() === [$sinDiagnostico->id])
            ->call('nextPage')
            ->set('buscar', 'epson   L3250')
            ->set('tipoEquipo', 'Impresora')
            ->set('departamento', 'Ingeniería')
            ->set('tecnico', 'Ana Ruiz')
            ->set('desde', '2026-11-20')
            ->set('hasta', '2026-11-20')
            ->call('sortBy', 'entrega_en')
            ->assertViewHas('servicios', fn ($rows): bool => $rows->currentPage() === 1
                && $rows->pluck('id')->all() === [$sinDiagnostico->id, $registrado->id])
            ->set('estado', 'registrado')
            ->assertViewHas('servicios', fn ($rows): bool => $rows->pluck('id')->all() === [$registrado->id])
            ->set('estado', 'sin_diagnostico')
            ->assertViewHas('servicios', fn ($rows): bool => $rows->pluck('id')->all() === [$sinDiagnostico->id])
            ->call('setVisibleColumns', ['diagnostico_exists', 'id', 'registrado_por'])
            ->assertSet('visibleColumns', ['id', 'diagnostico_exists'])
            ->assertSee('Departamento: Ingeniería')
            ->assertDontSeeHtml('diagnostico-cell-'.$sinDiagnostico->id.'-departamento')
            ->call('toggleColumn', 'diagnostico_exists')->call('toggleColumn', 'id')
            ->assertSet('visibleColumns', ['id'])
            ->set('desde', '2026-11-21')
            ->assertSee('La fecha final debe ser igual o posterior a la fecha inicial.')
            ->assertSee('Corrija los filtros para ver las hojas de servicio.')
            ->call('removeFilter', 'desde')->assertSet('desde', '')
            ->call('clearFilters')->assertSet('estado', '')->assertSet('hasta', '')
            ->assertSet('buscar', 'epson   L3250');
    }

    public function test_export_respects_search_filters_order_and_columns_across_all_pages(): void
    {
        $tecnico = $this->tecnico();
        $this->iniciarSesion($tecnico);
        $datos = [
            'tipo_aparato' => 'Impresora', 'marca' => 'Brother', 'modelo' => 'HL-L2350DW',
            'departamento' => 'Ingeniería', 'entrega_en' => '2026-11-20 23:59:59', 'registrado_por' => $tecnico->id,
        ];
        $servicios = ServicioTaller::factory()->count(13)->create($datos);
        $fueraDeFecha = ServicioTaller::factory()->create([...$datos, 'entrega_en' => '2026-11-21 00:00:00']);
        $fueraDeBusqueda = ServicioTaller::factory()->create([...$datos, 'marca' => 'Epson']);
        DiagnosticoTaller::factory()->create(['servicio_id' => $servicios->first()->id]);
        $params = [
            'buscar' => 'Brother HL-L2350DW', 'departamento' => 'Ingeniería', 'estado' => 'sin_diagnostico',
            'columns' => ['diagnostico_exists', 'id'], 'desde' => '2026-11-20', 'hasta' => '2026-11-20',
            'sortColumn' => 'id', 'sortDirection' => 'asc',
        ];
        ServicioTaller::factory()->create($datos);
        $route = 'taller.diagnostico.exportar';

        $this->get(route($route, [...$params, 'format' => 'print']))->assertOk()
            ->assertSee('Fecha de entrega: 2026-11-20')
            ->assertSeeInOrder(['N.º de hoja', 'Diagnóstico', $servicios[1]->folio(), $servicios->last()->folio()])
            ->assertDontSee($fueraDeFecha->folio())->assertDontSee($fueraDeBusqueda->folio())
            ->assertDontSee($servicios->first()->folio())->assertDontSee('Brother');
        $csv = $this->get(route($route, [...$params, 'format' => 'csv']))->assertDownload()->streamedContent();
        $lineas = preg_split('/\r?\n/', trim($csv));
        $this->assertCount(17, $lineas);
        $this->assertSame('Municipalidad de La Ceiba', str_getcsv($lineas[1], ',', '"', '')[0]);
        $this->assertStringStartsWith('"N.º de hoja",Diagnóstico', $lineas[3]);

        $xlsx = $this->get(route($route, [...$params, 'format' => 'xlsx']))->assertDownload()->streamedContent();
        $this->assertStringStartsWith("PK\x03\x04", $xlsx);
        $this->getJson(route($route, [...$params, 'columns' => ['registrado_por'], 'estado' => 'otro', 'hasta' => '2026-11-19']))
            ->assertUnprocessable()->assertJsonValidationErrors(['columns.0', 'estado', 'hasta']);
    }

    public function test_technician_can_change_assignment_and_print_the_persisted_diagnosis(): void
    {
        $tecnico = $this->tecnico();
        $this->iniciarSesion($tecnico);
        $nuevoTecnico = $this->tecnico('Ana Ruiz');
        $ingreso = IngresoTaller::factory()->emitido()->create(['color' => 'Negro']);
        $servicio = ServicioTaller::factory()->create([
            'ingreso_id' => $ingreso->id, 'departamento' => 'Ingeniería', 'tipo_aparato' => 'Impresora',
            'marca' => 'Epson', 'modelo' => 'L3250', 'numero_serie' => 'SER-102', 'numero_inventario' => 'INV-041',
            'tecnico_asignado' => 'Técnico histórico',
        ]);

        Livewire::test(Index::class)->call('abrirDiagnostico', $servicio->id)
            ->assertSet('tecnicoId', 'hoja')->assertSee('Técnico histórico (hoja de servicio)')
            ->assertSeeInOrder(['Impresora', 'Epson', 'L3250', 'SER-102', 'INV-041', 'Negro'])
            ->assertDontSeeHtml('id="diagnostico-descripcion-equipo"')
            ->set('tecnicoId', (string) $nuevoTecnico->id)->set('fecha', '2026-11-13')
            ->set('descripcionFallo', 'Los rodillos presentan desgaste.')
            ->call('guardar')->assertHasNoErrors()->assertDispatched('toast', type: 'success', message: 'Diagnóstico registrado.')
            ->assertSee(route('taller.diagnostico.imprimir', $servicio));

        $this->assertDatabaseHas(DiagnosticoTaller::class, [
            'servicio_id' => $servicio->id, 'registrado_por' => $tecnico->id,
            'departamento' => 'Ingeniería', 'tipo_aparato' => 'Impresora', 'marca' => 'Epson',
            'modelo' => 'L3250', 'numero_serie' => 'SER-102', 'numero_inventario' => 'INV-041', 'color' => 'Negro',
            'tecnico_asignado' => 'Ana Ruiz',
            'descripcion_fallo' => 'Los rodillos presentan desgaste.',
        ]);
        $this->assertSame('2026-11-13', $servicio->diagnostico()->sole()->fecha->toDateString());
        $ingreso->update(['color' => 'Blanco']);
        $servicio->update(['marca' => 'Otra marca']);
        $nuevoTecnico->update(['name' => 'Ana renombrada']);

        $this->get(route('taller.diagnostico.imprimir', $servicio))->assertOk()
            ->assertSee('Hoja de servicio N.º '.$servicio->folio())
            ->assertSee('viernes 13 de noviembre del año 2026')
            ->assertSeeInOrder(['Ingeniería', 'Epson', 'Negro', 'Los rodillos presentan desgaste.', 'Ana Ruiz'])
            ->assertDontSee('Ana renombrada')->assertDontSee('Otra marca')->assertDontSee('Blanco');
        $this->assertSame('Técnico histórico', $servicio->fresh()->tecnico_asignado);
    }

    public function test_invalid_date_fault_and_replacement_technician_are_rejected(): void
    {
        $this->iniciarSesion($this->tecnico());
        $inactivo = User::factory()->create(['activo' => false]);
        $inactivo->assignRole('Técnico');
        $servicio = ServicioTaller::factory()->create();

        Livewire::test(Index::class)->call('abrirDiagnostico', $servicio->id)
            ->assertDontSee($inactivo->name)
            ->set('fecha', '2026-02-29')->set('tecnicoId', (string) $inactivo->id)->set('descripcionFallo', '   ')
            ->call('guardar')->assertHasErrors(['fecha' => 'date_format', 'tecnicoId' => 'in', 'descripcionFallo' => 'required']);

        $this->assertDatabaseCount(DiagnosticoTaller::class, 0);
        $this->assertDatabaseEmpty('auditorias');
    }

    public function test_two_open_forms_keep_the_first_diagnosis_and_support_legacy_inventory_and_technician(): void
    {
        $this->iniciarSesion($this->tecnico());
        $configuracion = app(ConfiguracionTaller::class);
        $configuracion->guardar(['Encabezado inicial del diagnóstico'], null, 'María López');
        Equipo::factory()->create(['numero_inventario' => 'INV-42', 'numero_serie' => 'SER-42', 'color' => 'Gris']);
        $servicio = ServicioTaller::factory()->create([
            'numero_inventario' => ' inv-42 ', 'numero_serie' => 'SER-42', 'tecnico_asignado' => 'Técnico histórico',
        ]);
        $primero = Livewire::test(Index::class)->call('abrirDiagnostico', $servicio->id)->assertSee('Gris');
        $segundo = Livewire::test(Index::class)->call('abrirDiagnostico', $servicio->id);

        $primero->set('descripcionFallo', 'Primera revisión.')->call('guardar')->assertHasNoErrors();
        $configuracion->guardar(['Encabezado nuevo del diagnóstico'], null, 'Carlos Ruiz');
        $segundo->set('descripcionFallo', 'Segunda revisión.')->call('guardar')
            ->assertHasNoErrors()->assertDispatched('toast', type: 'info', message: 'Esta hoja de servicio ya tiene un diagnóstico.')
            ->assertSee('Ver diagnóstico');

        $this->assertDatabaseCount(DiagnosticoTaller::class, 1);
        $this->assertDatabaseCount(EncabezadosEmitidos::TABLA, 1);
        $this->get(route('taller.diagnostico.imprimir', $servicio))->assertOk()
            ->assertSee('Encabezado inicial del diagnóstico')->assertSee('María López')
            ->assertDontSee('Encabezado nuevo del diagnóstico')->assertDontSee('Carlos Ruiz');
        $this->assertDatabaseHas(DiagnosticoTaller::class, [
            'servicio_id' => $servicio->id, 'descripcion_fallo' => 'Primera revisión.', 'descripcion_equipo' => null,
            'color' => 'Gris', 'tecnico_asignado' => 'Técnico histórico',
        ]);
        $this->assertSame('creacion', Auditoria::query()->where('modelo', DiagnosticoTaller::class)->sole()->accion);
    }

    public function test_diagnosis_history_preserves_original_data_and_reports_only_changed_fields(): void
    {
        $tecnico = $this->tecnico();
        $this->iniciarSesion($tecnico);
        $servicio = ServicioTaller::factory()->create([
            'departamento' => 'Mantenimiento', 'marca' => 'Epson', 'tecnico_asignado' => 'Técnico original',
        ]);
        Livewire::test(Index::class)->call('abrirDiagnostico', $servicio->id)
            ->set('fecha', '2026-11-13')->set('descripcionFallo', 'Falla original')
            ->call('guardar')->assertHasNoErrors();
        $diagnostico = $servicio->diagnostico()->sole();
        $servicio->update(['departamento' => 'Otro departamento', 'marca' => 'Otra marca', 'tecnico_asignado' => 'Otro técnico']);

        $editor = $this->tecnico('Técnico editor');
        $this->iniciarSesion($editor);
        Livewire::test(Index::class)
            ->assertSeeHtml('aria-label="Editar diagnóstico de la hoja '.$servicio->folio().'"')
            ->assertSeeHtml('aria-label="Ver diagnóstico de la hoja '.$servicio->folio().'" title="Ver diagnóstico"')
            ->assertDontSeeText('Ver diagnóstico')
            ->call('editarDiagnostico', $servicio->id)
            ->assertSee('Guardar cambios')->assertSee('Mantenimiento')->assertSee('Epson')
            ->assertSet('fecha', '2026-11-13')->assertSet('descripcionFallo', 'Falla original')
            ->set('fecha', '2026-11-14')->set('descripcionFallo', 'Falla corregida')
            ->call('guardar')->assertHasNoErrors()->assertDispatched('toast', type: 'success', message: 'Cambios del diagnóstico guardados.');

        $diagnostico->refresh();
        $this->assertSame($tecnico->id, $diagnostico->registrado_por);
        $this->assertSame('Epson', $diagnostico->marca);
        $this->assertSame('Mantenimiento', $diagnostico->departamento);
        $this->assertSame('Técnico original', $diagnostico->tecnico_asignado);
        $this->assertDatabaseCount(DiagnosticoTaller::class, 1);
        $eventos = Auditoria::query()->where('modelo', DiagnosticoTaller::class)->orderBy('id')->get();
        $this->assertCount(2, $eventos);
        [$creacion, $edicion] = $eventos->all();
        $this->assertSame('creacion', $creacion->accion);
        $this->assertSame(array_keys(DiagnosticoTaller::CAMPOS_HISTORIAL), array_keys($creacion->valores_nuevos));
        $this->assertSame('Falla original', $creacion->valores_nuevos['descripcion_fallo']);
        $this->assertNull($creacion->valores_nuevos['numero_serie']);
        $this->assertSame('actualizacion', $edicion->accion);
        $this->assertSame($editor->id, $edicion->usuario_id);
        $this->assertSame(['fecha', 'descripcion_fallo'], array_keys($edicion->valores_nuevos));
        $this->assertSame('Falla original', $edicion->valores_anteriores['descripcion_fallo']);
        $this->assertSame('Falla corregida', $edicion->valores_nuevos['descripcion_fallo']);

        $fuente = HistorialMovimientosTable::FUENTE_DIAGNOSTICOS;
        Livewire::test(HistorialMovimientosIndex::class)->set('buscar', $servicio->folio())
            ->set('filtroTipo', 'creacion_diagnostico')->assertSeeHtml("verDetalle('{$fuente}', {$creacion->id})")
            ->call('verDetalle', $fuente, $creacion->id)->assertSee('Datos del diagnóstico')
            ->assertSee('13/11/2026')->assertSee('Epson')->assertSee('Falla original')->assertDontSee('Falla corregida')
            ->call('cerrarDetalle')->set('filtroTipo', 'edicion_diagnostico')
            ->call('verDetalle', $fuente, $edicion->id)
            ->assertSeeHtmlInOrder(['Campos editados', 'Fecha del diagnóstico', '13/11/2026', '14/11/2026', 'Descripción del fallo', 'Falla original', 'Falla corregida'])
            ->assertDontSee('Epson');
        $this->get(route('taller.diagnostico.imprimir', $servicio))->assertOk()->assertSee('Falla corregida')->assertDontSee('Otra marca');

        $exportacion = route('historial.movimientos.exportar', [
            'buscar' => $servicio->folio(), 'filtroArticuloTipo' => 'diagnostico_taller', 'columns' => ['tipo', 'articulo'], 'format' => 'print',
        ]);
        $this->get($exportacion)->assertOk()->assertSee('Creación de diagnóstico')->assertSee('Edición de diagnóstico');
        $lector = User::factory()->create(['activo' => true]);
        $lector->givePermissionTo(['historial.movimientos.ver', 'historial.movimientos.detalle', 'historial.movimientos.exportar']);
        $this->iniciarSesion($lector);
        Livewire::test(HistorialMovimientosIndex::class)->set('buscar', $servicio->folio())
            ->assertDontSeeHtml("verDetalle('{$fuente}', {$edicion->id})")
            ->call('verDetalle', $fuente, $edicion->id)->assertForbidden();
        $this->get($exportacion)->assertOk()->assertDontSee('Creación de diagnóstico')->assertDontSee('Edición de diagnóstico');
    }

    public function test_diagnosis_rejects_stale_edits_and_does_not_audit_unchanged_saves(): void
    {
        $this->iniciarSesion($this->tecnico());
        $diagnostico = DiagnosticoTaller::factory()->create(['descripcion_fallo' => 'Falla pendiente']);
        $anterior = Livewire::test(Index::class)->call('editarDiagnostico', $diagnostico->servicio_id);

        Livewire::test(Index::class)->call('editarDiagnostico', $diagnostico->servicio_id)
            ->call('guardar')->assertHasNoErrors()->assertDispatched('toast', type: 'info', message: 'El diagnóstico sigue sin cambios.');
        $this->assertDatabaseEmpty('auditorias');

        Livewire::test(Index::class)->call('editarDiagnostico', $diagnostico->servicio_id)
            ->set('descripcionFallo', 'Falla confirmada')->call('guardar')->assertHasNoErrors();
        $anterior->set('descripcionFallo', 'Falla obsoleta')->call('guardar')->assertHasErrors('diagnostico');

        $this->assertSame('Falla confirmada', $diagnostico->refresh()->descripcion_fallo);
        $this->assertSame(['descripcion_fallo' => 'Falla confirmada'], Auditoria::query()->sole()->valores_nuevos);
    }

    public function test_diagnosis_requires_workshop_access(): void
    {
        $diagnostico = DiagnosticoTaller::factory()->create();
        $documento = route('taller.diagnostico.imprimir', $diagnostico->servicio_id);
        $exportar = route('taller.diagnostico.exportar', ['columns' => ['id']]);

        $this->get(route('taller.diagnostico.index'))->assertRedirect(route('login'));
        $this->get($documento)->assertRedirect(route('login'));
        $this->get($exportar)->assertRedirect(route('login'));
        $this->iniciarSesion(User::factory()->create(['activo' => true]));
        $this->get(route('taller.diagnostico.index'))->assertForbidden();
        $this->get($documento)->assertForbidden();
        $this->get($exportar)->assertForbidden();
        Livewire::test(Index::class)->assertForbidden();
    }

    private function tecnico(string $nombre = 'Técnico actual'): User
    {
        $usuario = User::factory()->create(['activo' => true, 'name' => $nombre]);
        $this->seed(PermissionSeeder::class);
        $usuario->assignRole(Role::findOrCreate('Técnico'));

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
