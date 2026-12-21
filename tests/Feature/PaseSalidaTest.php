<?php

namespace Tests\Feature;

use App\Livewire\Historial\Movimientos\Index as HistorialMovimientosIndex;
use App\Livewire\Taller\Salidas\Index;
use App\Models\Auditoria;
use App\Models\Equipo;
use App\Models\IngresoTaller;
use App\Models\PaseSalida;
use App\Models\ServicioTaller;
use App\Models\User;
use App\Services\Movimientos\HistorialMovimientosTable;
use App\Services\Taller\ConfiguracionTaller;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PaseSalidaTest extends TestCase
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

    public function test_a_pass_from_a_service_prints_the_saved_equipment_and_authorization(): void
    {
        $tecnico = $this->iniciarSesionTecnico();
        $configuracion = app(ConfiguracionTaller::class);
        $configuracion->guardar(['Encabezado original del pase'], null, 'María López');
        $ingreso = IngresoTaller::factory()->emitido()->create([
            'tecnico_id' => $tecnico->id,
            'marca' => 'Marca del ingreso',
            'color' => 'Negro',
        ]);
        $servicio = ServicioTaller::factory()->create([
            'ingreso_id' => $ingreso->id,
            'departamento' => 'Catastro',
            'usuario' => 'Ana López',
            'tecnico_asignado' => $tecnico->name,
            'tipo_aparato' => 'Computadora portátil',
            'marca' => 'Brother',
            'modelo' => 'MFC-L2710DW',
            'numero_serie' => 'SER-152',
            'numero_inventario' => 'INV-049',
        ]);

        $this->get(route('taller.salidas.index', ['servicio' => $servicio->id]))
            ->assertOk()->assertSee('Nuevo pase de salida')->assertSee('Equipo de la hoja '.$servicio->folio());

        $formulario = Livewire::test(Index::class)->call('abrirPase', $servicio->id)
            ->assertSet('destino', 'Catastro')->assertSet('responsable', 'Ana López')
            ->set('fechaSalida', '2026-12-09')->set('destino', 'Desarrollo Comunitario')
            ->set('justificacion', 'Entrega del equipo después de la reparación.')
            ->call('guardar')->assertHasNoErrors();

        $pase = PaseSalida::sole();
        $formulario->assertRedirect(route('taller.salidas.imprimir', $pase));
        $this->get(route('taller.salidas.imprimir', $pase))->assertOk()->assertSee('Pase de salida '.$pase->folio().' emitido.');
        $this->assertSame($servicio->id, $pase->servicio_id);
        $this->assertSame($ingreso->id, $pase->ingreso_id);
        $this->assertSame($tecnico->id, $pase->registrado_por);

        $servicio->update(['marca' => 'Marca modificada posteriormente']);
        $configuracion->guardar(['Encabezado nuevo del pase'], null, 'Carlos Ruiz');
        $this->get(route('taller.salidas.imprimir', $pase))->assertOk()
            ->assertSeeInOrder([
                $pase->folio(), 'miércoles 9 de diciembre de 2026', 'Desarrollo Comunitario',
                'Computadora portátil', 'Brother', 'MFC-L2710DW', 'SER-152', 'INV-049', 'Negro',
                'Entrega del equipo después de la reparación.', $tecnico->name,
                'Gerencia Municipal', 'Responsable del equipo', 'Ana López', 'Jefatura de Informática', 'CC. Vigilancia',
            ])
            ->assertSee('Encabezado original del pase')->assertSee('María López')
            ->assertDontSee('Encabezado nuevo del pase')->assertDontSee('Carlos Ruiz')
            ->assertDontSee('Marca modificada posteriormente');
    }

    public function test_an_independent_service_requires_valid_details_and_is_saved_once_per_service(): void
    {
        $this->iniciarSesionTecnico();
        $equipo = Equipo::factory()->create(['color' => 'Gris']);
        $servicio = ServicioTaller::factory()->create([
            'numero_inventario' => $equipo->numero_inventario,
            'numero_serie' => $equipo->numero_serie,
        ]);
        $tecnicoInactivo = User::factory()->create(['activo' => false]);
        $tecnicoInactivo->assignRole('Técnico');
        $paseAnterior = PaseSalida::factory()->create();

        $segundoFormulario = Livewire::test(Index::class)->call('abrirPase', $servicio->id)
            ->set('justificacion', 'Segundo envío.');
        $formulario = Livewire::test(Index::class)->call('abrirPase', $servicio->id)
            ->assertSet('datosEquipo.color', 'Gris')
            ->assertSet('destino', $servicio->departamento)
            ->set('fechaSalida', '2026-02-30')
            ->set('tecnicoId', (string) $tecnicoInactivo->id)
            ->call('guardar')->assertHasErrors(['fechaSalida' => 'date_format', 'tecnicoId' => 'in', 'justificacion'])
            ->assertDispatched('toast', type: 'warning', message: 'Corrige los campos señalados antes de guardar.')
            ->set('tecnicoId', 'hoja')
            ->set('fechaSalida', '2026-12-09')->set('responsable', 'Luis Soto')
            ->set('justificacion', 'Traslado a otra sede.')
            ->call('guardar')->assertHasNoErrors();

        $pase = $servicio->paseSalida()->sole();
        $this->assertNull($pase->ingreso_id);
        $segundoFormulario->call('guardar')->assertRedirect(route('taller.salidas.imprimir', $pase));
        $this->assertDatabaseCount(PaseSalida::class, 2);
        $this->assertSame('creacion', Auditoria::query()->where('modelo', PaseSalida::class)->sole()->accion);

        $this->get(route('taller.salidas.index', ['servicio' => $servicio->id]))
            ->assertRedirect(route('taller.salidas.imprimir', $pase));
        $this->get(route('taller.salidas.historial'))->assertOk()
            ->assertSee($paseAnterior->folio())->assertDontSee($pase->folio());
    }

    public function test_the_table_only_lists_saved_services_and_combines_search_filters_columns_and_pagination(): void
    {
        $this->iniciarSesionTecnico();
        $ingreso = IngresoTaller::factory()->emitido()->create(['numero_inventario' => 'SIN-0001']);
        $datos = [
            'tipo_aparato' => 'Impresora', 'marca' => 'Epson', 'modelo' => 'L3250',
            'departamento' => 'Ingeniería', 'entrega_en' => '2026-12-08 12:00:00',
        ];
        $servicios = ServicioTaller::factory()->count(13)->create($datos);
        $emitido = $servicios->first();
        $pase = PaseSalida::factory()->create(['servicio_id' => $emitido->id]);

        Livewire::test(Index::class)
            ->assertSeeHtml('aria-controls="pases-salida-filters"')
            ->assertSeeHtml('aria-controls="pases-salida-columns"')
            ->assertSeeHtml('aria-controls="pases-salida-export"')
            ->assertDontSee($ingreso->numero_inventario)
            ->assertSee('Mostrando 12 de 13 hojas de servicio')
            ->call('nextPage')->assertSee('Página 2 de 2')
            ->assertSeeHtml('aria-label="Ver pase '.$pase->folio().'" title="Ver pase"')->assertDontSeeText('Ver pase')
            ->set('buscar', 'Epson L3250')->set('departamento', 'Ingeniería')
            ->set('desde', '2026-12-08')->set('hasta', '2026-12-08')
            ->set('estado', 'registrado')
            ->assertViewHas('servicios', fn ($rows): bool => $rows->currentPage() === 1 && $rows->pluck('id')->all() === [$emitido->id])
            ->call('setVisibleColumns', ['id', 'pase_salida_exists', 'registrado_por'])
            ->assertSet('visibleColumns', ['id', 'pase_salida_exists'])
            ->assertSee('Departamento: Ingeniería')
            ->call('sortBy', 'pase_salida_exists')->assertSet('sortDirection', 'asc')
            ->set('hasta', '2026-12-07')->assertSee('La fecha final debe ser igual o posterior a la fecha inicial.')
            ->call('clearFilters')->assertSet('buscar', 'Epson L3250');
    }

    public function test_pass_history_keeps_the_creation_snapshot_and_shows_only_edits(): void
    {
        $tecnico = $this->iniciarSesionTecnico();
        $ingreso = IngresoTaller::factory()->emitido()->create();
        $servicio = ServicioTaller::factory()->create([
            'ingreso_id' => $ingreso->id, 'departamento' => 'Catastro', 'marca' => 'Marca registrada', 'tecnico_asignado' => $tecnico->name,
        ]);
        Livewire::test(Index::class)->call('abrirPase', $servicio->id)
            ->set('fechaSalida', '2026-12-09')->set('justificacion', 'Justificación original')
            ->call('guardar')->assertHasNoErrors();
        $pase = $servicio->paseSalida()->sole();
        $servicio->update(['marca' => 'Otra marca', 'tecnico_asignado' => 'Otro técnico']);

        $editor = $this->iniciarSesionTecnico();
        Livewire::test(Index::class)->assertSeeHtml('aria-label="Editar pase '.$pase->folio().'"')
            ->call('editarPase', $pase->id)->assertSee('Guardar cambios')->assertSee('Marca registrada')
            ->assertSet('fechaSalida', '2026-12-09')->assertSet('justificacion', 'Justificación original')
            ->set('justificacion', '')->call('guardar')->assertHasErrors('justificacion')
            ->set('fechaSalida', '2026-12-10')->set('justificacion', 'Justificación corregida')
            ->call('guardar')->assertHasNoErrors()->assertRedirect(route('taller.salidas.imprimir', $pase));

        $pase->refresh();
        $this->assertSame($tecnico->id, $pase->registrado_por);
        $this->assertSame($servicio->id, $pase->servicio_id);
        $this->assertSame($ingreso->id, $pase->ingreso_id);
        $this->assertSame('Marca registrada', $pase->marca);
        $this->assertSame($tecnico->name, $pase->tecnico_asignado);
        $this->assertDatabaseCount(PaseSalida::class, 1);
        $auditorias = Auditoria::query()->where('modelo', PaseSalida::class)->orderBy('id')->get();
        $this->assertCount(2, $auditorias);
        [$creacion, $edicion] = $auditorias->all();
        $this->assertSame('creacion', $creacion->accion);
        $this->assertSame(array_keys(PaseSalida::CAMPOS_HISTORIAL), array_keys($creacion->valores_nuevos));
        $this->assertSame('Justificación original', $creacion->valores_nuevos['justificacion']);
        $this->assertNull($creacion->valores_nuevos['numero_serie']);
        $this->assertSame('actualizacion', $edicion->accion);
        $this->assertSame($editor->id, $edicion->usuario_id);
        $this->assertSame(['fecha_salida', 'justificacion'], array_keys($edicion->valores_nuevos));
        $this->assertSame('Justificación original', $edicion->valores_anteriores['justificacion']);
        $this->assertSame('Justificación corregida', $edicion->valores_nuevos['justificacion']);

        $fuente = HistorialMovimientosTable::FUENTE_PASES;
        Livewire::test(HistorialMovimientosIndex::class)->set('buscar', $pase->folio())
            ->set('filtroTipo', 'creacion_pase_salida')->assertSeeHtml("verDetalle('{$fuente}', {$creacion->id})")
            ->call('verDetalle', $fuente, $creacion->id)->assertSee('Datos del pase de salida')
            ->assertSee('Marca registrada')->assertSee('Justificación original')->assertDontSee('Justificación corregida')
            ->call('cerrarDetalle')->set('filtroTipo', 'edicion_pase_salida')
            ->call('verDetalle', $fuente, $edicion->id)
            ->assertSeeHtmlInOrder(['Campos editados', 'Fecha de salida', '09/12/2026', '10/12/2026', 'Justificación', 'Justificación original', 'Justificación corregida'])
            ->assertDontSee('Marca registrada');
        $this->get(route('taller.salidas.imprimir', $pase))->assertOk()->assertSee('Justificación corregida')->assertDontSee('Otra marca');

        $exportacion = route('historial.movimientos.exportar', [
            'buscar' => $pase->folio(), 'filtroArticuloTipo' => 'pase_salida_taller', 'columns' => ['tipo', 'articulo'], 'format' => 'print',
        ]);
        $this->get($exportacion)->assertOk()->assertSee('Creación de pase de salida')->assertSee('Edición de pase de salida');
        $lector = User::factory()->create(['activo' => true]);
        $lector->givePermissionTo(['historial.movimientos.ver', 'historial.movimientos.detalle', 'historial.movimientos.exportar']);
        $this->iniciarSesion($lector);
        Livewire::test(HistorialMovimientosIndex::class)->set('buscar', $pase->folio())
            ->assertDontSeeHtml("verDetalle('{$fuente}', {$edicion->id})")
            ->call('verDetalle', $fuente, $edicion->id)->assertForbidden();
        $this->get($exportacion)->assertOk()->assertDontSee('Creación de pase de salida')->assertDontSee('Edición de pase de salida');
    }

    public function test_previous_passes_can_be_edited_without_a_service_or_overwriting_newer_changes(): void
    {
        $this->iniciarSesionTecnico();
        $pase = PaseSalida::factory()->create(['destino' => 'Bodega anterior', 'tecnico_asignado' => 'Técnico histórico']);
        $this->get(route('taller.salidas.historial'))->assertOk()
            ->assertSeeHtml('aria-label="Editar pase '.$pase->folio().'"')
            ->assertSeeHtml('aria-label="Ver pase '.$pase->folio().'" title="Ver pase"')
            ->assertDontSeeText('Ver pase');
        $anterior = Livewire::test(Index::class)->call('editarPase', $pase->id)->assertSee('Técnico histórico');

        Livewire::test(Index::class)->call('editarPase', $pase->id)
            ->call('guardar')->assertHasNoErrors()->assertRedirect(route('taller.salidas.imprimir', $pase));
        $this->assertDatabaseEmpty('auditorias');

        Livewire::test(Index::class)->call('editarPase', $pase->id)
            ->set('destino', 'Bodega nueva')->call('guardar')->assertHasNoErrors();
        $anterior->set('destino', 'Bodega obsoleta')->call('guardar')->assertHasErrors('pase');

        $pase->refresh();
        $this->assertNull($pase->servicio_id);
        $this->assertSame('Bodega nueva', $pase->destino);
        $this->assertSame('Técnico histórico', $pase->tecnico_asignado);
        $this->assertSame(['destino' => 'Bodega nueva'], Auditoria::query()->sole()->valores_nuevos);
    }

    public function test_export_uses_the_same_filters_order_and_visible_columns_across_all_pages(): void
    {
        $this->iniciarSesionTecnico();
        $datos = ['marca' => 'Epson', 'modelo' => 'L3250', 'departamento' => 'Ingeniería', 'entrega_en' => '2026-12-08 12:00:00'];
        $resultados = ServicioTaller::factory()->count(13)->create($datos);
        $emitido = ServicioTaller::factory()->create($datos);
        PaseSalida::factory()->create(['servicio_id' => $emitido->id]);
        $otraMarca = ServicioTaller::factory()->create([...$datos, 'marca' => 'Brother']);
        $params = [
            'buscar' => 'Epson L3250', 'departamento' => 'Ingeniería', 'estado' => 'pendiente', 'desde' => '2026-12-08', 'hasta' => '2026-12-08',
            'columns' => ['pase_salida_exists', 'id'], 'sortColumn' => 'id', 'sortDirection' => 'asc',
        ];

        $this->get(route('taller.salidas.exportar', [...$params, 'format' => 'print']))->assertOk()
            ->assertSeeInOrder(['N.º de hoja', 'Estado del pase', $resultados->first()->folio(), $resultados->last()->folio()])
            ->assertDontSee($emitido->folio())->assertDontSee($otraMarca->folio())->assertDontSee('Epson');
        $csv = $this->get(route('taller.salidas.exportar', [...$params, 'format' => 'csv']))->assertDownload()->streamedContent();
        $lineas = preg_split('/\r?\n/', trim($csv));
        $this->assertCount(17, $lineas);
        $this->assertSame('Municipalidad de La Ceiba', str_getcsv($lineas[1], ',', '"', '')[0]);
        $xlsx = $this->get(route('taller.salidas.exportar', [...$params, 'format' => 'xlsx']))->assertDownload()->streamedContent();
        $this->assertStringStartsWith("PK\x03\x04", $xlsx);
    }

    public function test_workshop_access_is_required_and_only_existing_service_sheets_can_be_used(): void
    {
        $pase = PaseSalida::factory()->create();
        $this->get(route('taller.salidas.index'))->assertRedirect(route('login'));
        $this->get(route('taller.salidas.imprimir', $pase))->assertRedirect(route('login'));
        $this->get(route('taller.salidas.exportar'))->assertRedirect(route('login'));

        $this->iniciarSesion(User::factory()->create(['activo' => true]));
        $this->get(route('taller.salidas.index'))->assertForbidden();
        $this->get(route('taller.salidas.imprimir', $pase))->assertForbidden();
        $this->get(route('taller.salidas.exportar'))->assertForbidden();
        Livewire::test(Index::class)->assertForbidden();

        $this->iniciarSesionTecnico();
        $this->get(route('taller.salidas.index', ['servicio' => 999]))->assertNotFound();
    }

    private function iniciarSesionTecnico(): User
    {
        $tecnico = User::factory()->create(['activo' => true]);
        $this->seed(PermissionSeeder::class);
        $tecnico->assignRole(Role::findOrCreate('Técnico'));
        $this->iniciarSesion($tecnico);

        return $tecnico;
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
