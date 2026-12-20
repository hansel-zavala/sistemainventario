<?php

namespace Tests\Feature;

use App\Livewire\Movimientos\Prestamos\Index;
use App\Models\Departamento;
use App\Models\Equipo;
use App\Models\Herramienta;
use App\Models\Prestamo;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\Movimientos\Devoluciones\DevolucionesTable;
use App\Services\Movimientos\HistorialMovimientosTable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PrestamosTableTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function migrateFreshUsing(): array
    {
        return ['--realpath' => true, '--path' => array_values(array_filter(
            glob(database_path('migrations/*.php')),
            fn (string $path): bool => ! str_contains($path, '082647_upgrade_prestamos'),
        ))];
    }

    public function test_history_and_export_share_asset_destination_date_and_state_filters(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 16));
        $user = User::factory()->conRol()->create(['activo' => true]);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $archive = Departamento::factory()->create(['nombre' => 'Archivo histórico', 'activo' => false]);
        $office = Departamento::factory()->create();
        $equipment = Equipo::factory()->create(['numero_inventario' => 'EQ-HIST-42']);
        $tool = Herramienta::factory()->create(['nombre' => 'Taladro de respaldo']);
        $first = $this->loan($user, $archive, '2026-11-08 00:00:00', 'Primer préstamo');
        $last = $this->loan($user, $archive, '2026-11-08 23:59:59', 'Último préstamo');
        $outside = $this->loan($user, $office, '2026-11-08 15:00:00', 'Otro destino');

        foreach ([$first, $last, $outside] as $loan) {
            $loan->detalles()->create(['equipo_id' => $equipment->id, 'cantidad_prestada' => 1, 'cantidad_devuelta' => 0, 'estado' => 'prestado']);
        }
        $first->detalles()->create(['herramienta_id' => $tool->id, 'cantidad_prestada' => 3, 'cantidad_devuelta' => 1, 'estado' => 'prestado']);

        Livewire::actingAs($user)->test(Index::class)
            ->set('buscar', 'EQ-HIST-42')->set('tipoArticulo', 'herramienta_cantidad')->assertSee('0 resultados')
            ->set('tipoArticulo', 'equipo')->set('filtroEstado', 'vencido')->set('destino', (string) $archive->id)
            ->set('desde', '2026-11-08')->set('hasta', '2026-11-08')->set('orden', 'antiguos')
            ->assertSee('Departamento destino: Archivo histórico')->assertSee('Taladro de respaldo')
            ->assertSeeHtml('>Vencido</span>')
            ->assertViewHas('prestamos', fn ($rows): bool => $rows->pluck('id')->all() === [$first->id, $last->id])
            ->assertSee('Página 1 de 1')->assertSee('wire:click="nextPage" disabled', false)
            ->set('desde', '2026-11-09')->assertSee('La fecha final debe ser igual o posterior a la fecha inicial.')
            ->assertSee('disabled @click="menu = menu', false)
            ->call('clearFilters')->assertSet('buscar', 'EQ-HIST-42')->assertSet('orden', 'recientes');

        $this->get(route('movimientos.prestamos.exportar', [
            'format' => 'print', 'columns' => ['destino', 'articulo', 'observaciones'], 'buscar' => 'EQ-HIST-42',
            'tipoArticulo' => 'equipo', 'filtroEstado' => 'vencido', 'destino' => $archive->id,
            'desde' => '2026-11-08', 'hasta' => '2026-11-08', 'orden' => 'antiguos',
        ]))->assertOk()->assertSee('Archivo histórico')->assertSee('Taladro de respaldo')
            ->assertSeeInOrder(['Primer préstamo', 'Último préstamo'])->assertDontSee('Otro destino');
    }

    public function test_history_paginates_by_loan_and_resets_when_order_changes(): void
    {
        $user = User::factory()->conRol()->create(['activo' => true]);
        $department = Departamento::factory()->create();
        foreach (range(1, 11) as $day) {
            $this->loan($user, $department, sprintf('2026-11-%02d 00:00:00', $day), 'Registro '.$day);
        }

        Livewire::actingAs($user)->test(Index::class)
            ->assertSee('Mostrando 10 de 11 préstamos encontrados')->call('nextPage')->assertSee('Página 2 de 2')
            ->set('orden', 'antiguos')->assertSet('paginators.page', 1)->assertSee('Página 1 de 2');
    }

    public function test_new_loan_shows_available_stock_and_records_the_selected_return_time(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 11, 16)->setTime(10, 0));
        $user = User::factory()->conRol()->create(['activo' => true]);
        $department = Departamento::factory()->create();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $unit = UnidadMedida::factory()->create([
            'nombre_singular' => 'Metro', 'nombre_plural' => 'Metros', 'permite_decimales' => true,
        ]);
        $tool = Herramienta::factory()->for($unit, 'unidadMedida')->create(['cantidad_actual' => 10]);
        $equipment = Equipo::factory()->for(Departamento::factory()->state(['nombre' => 'Informática']))->create();
        $existingLoan = $this->loan($user, $department, '2026-11-08 08:34:00', 'Préstamo anterior.');
        $existingLoan->detalles()->create([
            'herramienta_id' => $tool->id, 'cantidad_prestada' => 3.5, 'cantidad_devuelta' => 1.25, 'estado' => 'prestado',
        ]);

        $form = Livewire::actingAs($user)->test(Index::class)->call('nuevoPrestamo')
            ->set('departamentoDestinoId', (string) $department->id)
            ->set('personaRecibe', 'Laura Responsable')
            ->set('fechaPrevistaDevolucion', '2026-11-20T14:35')
            ->set('activosSeleccionados.0.tipo', 'herramienta_cantidad')
            ->set('activosSeleccionados.0.item_id', (string) $tool->id)
            ->set('activosSeleccionados.0.cantidad', '2.5')
            ->call('agregarActivo')
            ->set('activosSeleccionados.1.tipo', 'equipo')
            ->set('activosSeleccionados.1.item_id', (string) $equipment->id);

        $form->assertSeeText('7.75 metros')->assertSeeText('2.5 metros')->assertSeeText('1 unidad')
            ->call('guardarPrestamo')->assertHasNoErrors()
            ->assertDispatched('toast', type: 'success', title: 'Reserva registrada')
            ->assertSet('mostrarModal', false);

        $this->assertDatabaseHas('prestamos', [
            'departamento_destino_id' => $department->id,
            'persona_recibe' => 'Laura Responsable',
            'fecha_prevista_devolucion' => '2026-11-20 14:35:00',
            'estado' => 'pendiente_firma',
        ]);

        $loan = Prestamo::where('persona_recibe', 'Laura Responsable')->sole();
        $form->assertSet('firmaId', $loan->id)->assertSee('Imprimir hoja de compromiso')
            ->call('cerrarFirma')->assertSee('Pendiente de firma')
            ->assertViewHas('equipos', fn ($items): bool => ! $items->contains($equipment))
            ->call('abrirFirma', $loan->id)->call('adjuntarFirma')->assertHasErrors(['archivo', 'confirmarFirma'])
            ->assertDispatched('toast', type: 'warning', message: 'Corrige los campos señalados antes de guardar.')
            ->set('archivo', UploadedFile::fake()->createWithContent('archivo.txt', 'Texto'))
            ->call('adjuntarFirma')->assertHasErrors('archivo');

        $this->assertFalse(app(HistorialMovimientosTable::class)->equipmentTimeline($equipment->id)->exists());
        $this->assertFalse(app(DevolucionesTable::class)->query(['filtroEstado' => 'todos'])->whereKey($loan)->exists());
        $this->get(route('movimientos.prestamos.imprimir', $loan))->assertOk()
            ->assertSee('Laura Responsable')->assertSee('2.5 Metros')->assertSee($equipment->numero_inventario)
            ->assertSee('Firma de quien recibe')->assertSee('Firma del jefe de Informática');
        $this->get(route('movimientos.prestamos.firmado', $loan))->assertNotFound();

        $form->set('archivo', UploadedFile::fake()->createWithContent('hoja.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF"))
            ->set('confirmarFirma', true)->call('adjuntarFirma')->assertHasNoErrors()
            ->assertDispatched('toast', type: 'success', title: 'Préstamo activo')
            ->assertSet('firmaId', null)->assertSee('Descargar hoja firmada');
        $this->assertSame('activo', $loan->refresh()->estado);
        $this->assertSame($user->id, $loan->firma_adjuntada_por);
        Storage::disk('local')->assertExists($loan->archivo_firmado);
        $this->get(route('movimientos.prestamos.firmado', $loan))->assertDownload('prestamo-'.$loan->id.'-firmado.pdf');
        $this->assertTrue(app(HistorialMovimientosTable::class)->equipmentTimeline($equipment->id)->exists());
        $this->assertTrue(app(DevolucionesTable::class)->query([])->whereKey($loan)->exists());
    }

    public function test_equipment_from_another_department_is_hidden_and_rejected_even_if_selected_manually(): void
    {
        $user = User::factory()->conRol()->create();
        $other = Equipo::factory()->create();
        $form = Livewire::actingAs($user)->test(Index::class)->call('nuevoPrestamo')
            ->assertSee('un único departamento activo')->assertViewHas('equipos', fn ($items): bool => $items->isEmpty());
        $it = Departamento::factory()->create(['nombre' => 'Departamento de Informática']);
        $eligible = Equipo::factory()->for($it)->create();

        $form->set('departamentoDestinoId', (string) $it->id)
            ->set('personaRecibe', 'Laura Responsable')
            ->set('fechaPrevistaDevolucion', now()->addDay()->format('Y-m-d\TH:i'))
            ->set('activosSeleccionados.0.tipo', 'equipo')
            ->assertViewHas('equipos', fn ($items): bool => $items->modelKeys() === [$eligible->id])
            ->set('activosSeleccionados.0.item_id', (string) $other->id)
            ->call('guardarPrestamo')->assertHasErrors('activosSeleccionados.0.cantidad')
            ->assertDispatched('toast', type: 'warning')
            ->assertSee('Solo se pueden prestar equipos del Departamento de Informática');
        $this->assertDatabaseCount('prestamos', 0);
    }

    public function test_reassigned_equipment_cannot_be_activated_with_a_signed_sheet(): void
    {
        Storage::fake('local');
        $user = User::factory()->conRol()->create();
        $it = Departamento::factory()->create(['nombre' => 'Informática']);
        $destination = Departamento::factory()->create();
        $equipment = Equipo::factory()->for($it)->create();
        $loan = $this->loan($user, $destination, now()->toDateTimeString(), 'Reserva');
        $loan->update(['estado' => 'pendiente_firma', 'fecha_prevista_devolucion' => now()->addDay()]);
        $loan->detalles()->create(['equipo_id' => $equipment->id, 'cantidad_prestada' => 1, 'cantidad_devuelta' => 0, 'estado' => 'prestado']);
        $equipment->update(['departamento_id' => $destination->id]);

        Livewire::actingAs($user)->test(Index::class)->call('abrirFirma', $loan->id)
            ->set('archivo', UploadedFile::fake()->createWithContent('hoja.pdf', "%PDF-1.4\n%%EOF"))
            ->set('confirmarFirma', true)->call('adjuntarFirma')->assertHasErrors('archivo')
            ->assertSee('Todos los equipos deben estar activos y pertenecer a Informática');
        $this->assertSame('pendiente_firma', $loan->refresh()->estado);
        $this->assertNull($loan->archivo_firmado);
        $this->assertSame([], Storage::disk('local')->allFiles('prestamos'));
    }

    public function test_cancelling_an_unsigned_reservation_releases_the_equipment(): void
    {
        $user = User::factory()->conRol()->create(['activo' => true]);
        $equipment = Equipo::factory()->for(Departamento::factory()->state(['nombre' => 'Informática']))->create();
        $loan = $this->loan($user, Departamento::factory()->create(), '2026-11-08', 'Reserva');
        $loan->update(['estado' => 'pendiente_firma']);
        $loan->detalles()->create(['equipo_id' => $equipment->id, 'cantidad_prestada' => 1, 'cantidad_devuelta' => 0, 'estado' => 'prestado']);

        Livewire::actingAs($user)->test(Index::class)->call('abrirFirma', $loan->id)
            ->call('cancelarReserva')->assertDispatched('toast', type: 'success', title: 'Reserva cancelada')
            ->assertSee('Reserva cancelada sin entrega')
            ->assertViewHas('equipos', fn ($items): bool => $items->contains($equipment));

        $this->assertSame('cancelado', $loan->refresh()->estado);
        $this->assertSame('cancelado', $loan->detalles()->sole()->estado);
    }

    public function test_active_loan_card_shows_pending_units_and_all_asset_details(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 9)->setTime(12, 0));
        $user = User::factory()->conRol()->create(['name' => 'Usuario de inventario', 'activo' => true]);
        $department = Departamento::factory()->create(['nombre' => 'Archivo']);
        $tool = Herramienta::factory()->create(['nombre' => 'Taladro de banco', 'tipo_control' => 'cantidad', 'codigo_interno' => 'HT-042']);
        $equipment = Equipo::factory()->create(['modelo' => 'Equipo de prueba', 'numero_inventario' => 'EQ-HIST-42']);
        $loan = $this->loan($user, $department, '2026-11-08 08:34:00', 'Verificar la entrega.');
        $loan->detalles()->createMany([
            ['herramienta_id' => $tool->id, 'cantidad_prestada' => 3.5, 'cantidad_devuelta' => 1.25, 'estado' => 'prestado'],
            ['equipo_id' => $equipment->id, 'cantidad_prestada' => 1, 'cantidad_devuelta' => 0, 'estado' => 'prestado'],
        ]);

        $history = Livewire::actingAs($user)->test(Index::class);

        $history->assertSeeHtmlInOrder([
            "Préstamo #{$loan->id}", 'Activo', '08/11/2026 08:34 AM', 'Devolución prevista',
            '10/11/2026 12:00 AM', 'Ver artículos', 'Ocultar detalle',
            'Destino', 'Archivo', 'Recibe', 'Ana Responsable', 'Registrado por', 'Usuario de inventario',
            '2 artículos prestados', '3.25 unidades pendientes de devolución',
            'Activo / Código', 'Prestado', 'Devuelto', 'Pendiente',
            'Taladro de banco', 'Herramienta por cantidad · HT-042', '3.5', '1.25', '2.25',
            'Equipo de prueba', 'Equipo · EQ-HIST-42', '2 artículos en el préstamo', 'Devolución pendiente', 'Verificar la entrega.',
        ])->assertSeeHtml('aria-controls="prestamo-'.$loan->id.'-detail"');
    }

    public function test_completed_loan_card_summarizes_the_single_returned_asset(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 16));
        $user = User::factory()->conRol()->create(['activo' => true]);
        $department = Departamento::factory()->create();
        $tool = Herramienta::factory()->create(['nombre' => 'Martillo', 'codigo_interno' => 'MAR-02']);
        $loan = $this->loan($user, $department, '2026-11-08 08:34:00', 'Entrega completada.');
        $loan->update(['estado' => 'completado']);
        $loan->detalles()->create(['herramienta_id' => $tool->id, 'cantidad_prestada' => 4, 'cantidad_devuelta' => 4, 'estado' => 'devuelto']);

        $history = Livewire::actingAs($user)->test(Index::class);

        $history->assertSeeHtmlInOrder([
            "Préstamo #{$loan->id}", 'Completado', 'Ver artículos', 'Martillo', 'Todos los artículos han sido devueltos',
            'Activo / Código', 'Martillo', 'MAR-02', '1 artículo en el préstamo', 'Sin pendientes',
        ])->assertDontSeeText('Devolución pendiente');
    }

    public function test_read_only_users_cannot_manage_or_access_loan_documents(): void
    {
        $user = User::factory()->conRol()->create();
        Role::findByName(User::ROL_TECNICO)->revokePermissionTo('movimientos.prestamos.registrar');
        $loan = $this->loan($user, Departamento::factory()->create(), '2026-11-08', 'Reserva');
        $loan->update(['estado' => 'pendiente_firma']);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));

        $this->get(route('movimientos.prestamos.imprimir', $loan))->assertForbidden();
        $this->get(route('movimientos.prestamos.firmado', $loan))->assertForbidden();
        Livewire::actingAs($user)->test(Index::class)->assertDontSee('Imprimir o subir hoja firmada')
            ->call('abrirFirma', $loan->id)->assertForbidden();
    }

    private function loan(User $user, Departamento $department, string $date, string $notes): Prestamo
    {
        return Prestamo::create([
            'departamento_destino_id' => $department->id, 'persona_recibe' => 'Ana Responsable',
            'fecha_prestamo' => $date, 'fecha_prevista_devolucion' => '2026-11-10',
            'estado' => 'activo', 'registrado_por' => $user->id, 'observaciones' => $notes,
        ]);
    }
}
