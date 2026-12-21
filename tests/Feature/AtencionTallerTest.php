<?php

namespace Tests\Feature;

use App\Livewire\Administracion\Configuracion\Taller as EditorTaller;
use App\Livewire\Historial\Movimientos\Index as HistorialMovimientosIndex;
use App\Livewire\Taller\Atencion\Detalle;
use App\Livewire\Taller\Diagnostico\Index as DiagnosticoIndex;
use App\Livewire\Taller\Ingresos\Formulario;
use App\Livewire\Taller\Salidas\Index as SalidasIndex;
use App\Livewire\Taller\Servicio\Index as ServicioIndex;
use App\Models\Auditoria;
use App\Models\DiagnosticoTaller;
use App\Models\Equipo;
use App\Models\IngresoTaller;
use App\Models\PaseSalida;
use App\Models\ServicioTaller;
use App\Models\User;
use App\Services\Movimientos\HistorialMovimientosTable;
use App\Services\Taller\EncabezadosEmitidos;
use App\Services\Taller\Ingresos\RegistrarIngresoTaller;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AtencionTallerTest extends TestCase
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

    public function test_workshop_routes_require_workshop_access(): void
    {
        $ingreso = IngresoTaller::factory()->emitido()->create();
        $rutas = [
            route('taller.atencion.index'),
            route('taller.atencion.nueva'),
            route('taller.atencion.ver', $ingreso),
            route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'documentos']),
        ];

        foreach ($rutas as $ruta) {
            $this->get($ruta)->assertRedirect(route('login'));
        }
        $this->iniciarSesion(User::factory()->create(['activo' => true]));
        foreach ($rutas as $ruta) {
            $this->get($ruta)->assertForbidden();
        }
    }

    public function test_an_intake_resumes_in_the_workflow_from_draft_to_signature(): void
    {
        $this->iniciarSesionTecnico();
        Storage::fake(RegistrarIngresoTaller::DISCO_FIRMAS);
        $equipo = Equipo::factory()->create();

        $this->get(route('taller.atencion.index'))->assertOk()->assertSee('Atención de Taller')
            ->assertSee(route('taller.atencion.nueva'));
        $this->get(route('taller.atencion.nueva'))->assertOk()
            ->assertSeeInOrder(['aria-label="Etapas de la atención"', 'aria-current="step"', 'Ingreso', 'Servicio', 'Diagnóstico', 'Pase de salida', 'Documentos'], false)
            ->assertSee('Guardar borrador');

        $formulario = Livewire::test(Formulario::class, ['enAtencion' => true])
            ->set('datos.entregado_por', 'Ana Flores')->call('guardarBorrador')->assertHasNoErrors();
        $ingreso = IngresoTaller::query()->sole();
        $urlIngreso = route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'ingreso']);
        $urlServicio = route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'servicio']);
        $formulario->assertRedirect($urlIngreso);
        $this->get(route('taller.atencion.index'))->assertOk()->assertSee(route('taller.atencion.ver', $ingreso));
        $this->get(route('taller.atencion.ver', $ingreso))->assertOk()->assertSee('Editar borrador')->assertSee('Ana Flores');
        $this->get($urlServicio)->assertForbidden();

        Livewire::test(Formulario::class, ['ingreso' => $ingreso, 'enAtencion' => true])
            ->call('seleccionarEquipo', $equipo->id)
            ->set('datos.condicion_equipo', 'Usado')->set('datos.estado_fisico', 'Bueno')
            ->set('datos.motivo', 'Revisión técnica')->set('datos.autoriza_respaldo', '0')
            ->call('emitir')->assertHasNoErrors()->assertRedirect($urlIngreso);
        $this->get($urlIngreso)->assertOk()->assertSee('Adjunta la hoja de ingreso firmada para continuar a Servicio.')
            ->assertSee('Adjuntar hoja firmada')->assertDontSee('Continuar a Servicio')
            ->assertDontSee(route('taller.servicio.index', ['ingreso' => $ingreso->id]));
        $this->get($urlServicio)->assertForbidden();

        $pdf = UploadedFile::fake()->createWithContent('hoja.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
        Livewire::test(Formulario::class, ['ingreso' => $ingreso->refresh(), 'enAtencion' => true])
            ->set('archivo', $pdf)->set('confirmarFirma', true)
            ->call('adjuntarFirma')->assertHasNoErrors()->assertRedirect($urlIngreso);
        $this->get($urlIngreso)->assertOk()->assertSeeInOrder(['Descargar hoja firmada', 'Imprimir hoja', 'Continuar a Servicio']);
        $this->get(route('taller.atencion.ver', $ingreso))->assertOk()->assertSee('Guardar hoja de servicio');
        $this->get($urlServicio)->assertOk();
        $this->get(route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'diagnostico']))->assertForbidden();
        $this->assertDatabaseCount('ingresos_taller', 1);
        $this->assertDatabaseEmpty('servicios_taller');
        $this->assertSame(['creacion', 'actualizacion'], Auditoria::query()->where('modelo', IngresoTaller::class)->orderBy('id')->pluck('accion')->all());
    }

    public function test_a_previous_pass_is_recognized_without_inventing_a_diagnosis(): void
    {
        $this->iniciarSesionTecnico();
        $ingreso = IngresoTaller::factory()->emitido()->create(['firmado_en' => now()]);
        $servicio = ServicioTaller::factory()->create(['ingreso_id' => $ingreso->id]);
        $pase = PaseSalida::factory()->create(['servicio_id' => $servicio->id]);

        $this->get(route('taller.atencion.ver', $ingreso))->assertOk()
            ->assertSee('Sin diagnóstico registrado')
            ->assertDontSee('Imprimir diagnóstico')
            ->assertSee(route('taller.servicio.imprimir', $servicio))
            ->assertSee(route('taller.salidas.imprimir', $pase));
        Livewire::test(Detalle::class, ['ingreso' => $ingreso, 'etapa' => 'servicio'])
            ->assertDontSee('¿Se realizará un diagnóstico a este equipo?')
            ->call('decidirDiagnostico', 'si')->assertStatus(409);
        $ingreso->firmado_en = null;
        $ingreso->save();
        $this->get(route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'documentos']))->assertForbidden();
    }

    public function test_signed_workflow_saves_one_linked_service_and_then_requests_a_decision(): void
    {
        $this->iniciarSesionTecnico();
        $sinFirma = IngresoTaller::factory()->emitido()->create();
        Livewire::test(ServicioIndex::class, ['ingresoAtencion' => $sinFirma])->assertForbidden();
        $ingreso = IngresoTaller::factory()->emitido()->create([
            'firmado_en' => now(), 'entregado_por' => 'Ana Flores', 'departamento_nombre' => 'Catastro',
        ]);
        $urlServicio = route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'servicio']);
        $this->get($urlServicio)->assertOk()->assertSee('Guardar hoja de servicio')->assertDontSee('Quitar vínculo');
        Livewire::test(Detalle::class, ['ingreso' => $ingreso, 'etapa' => 'servicio'])
            ->call('decidirDiagnostico', 'no')->assertStatus(409);
        $primero = Livewire::test(ServicioIndex::class, ['ingresoAtencion' => $ingreso]);
        $segundo = Livewire::test(ServicioIndex::class, ['ingresoAtencion' => $ingreso]);

        $primero->assertSet('datos.usuario', 'Ana Flores')->assertSet('datos.departamento', 'Catastro')
            ->set('datos.entrega_en', '2026-12-11T09:30')->set('datos.trabajo_realizado', 'Revisión inicial')
            ->call('guardar')->assertHasNoErrors()->assertRedirect($urlServicio);
        $segundo->call('guardar')->assertRedirect($urlServicio);

        $servicio = ServicioTaller::query()->sole();
        $this->assertSame($ingreso->id, $servicio->ingreso_id);
        $this->assertNull($servicio->diagnostico_requerido);
        $this->assertSame('creacion', Auditoria::query()->where('modelo', ServicioTaller::class)->sole()->accion);
        $this->get($urlServicio)->assertOk()->assertSee('¿Se realizará un diagnóstico a este equipo?')->assertSee('Pendiente de responder');
    }

    public function test_decision_controls_the_next_step_and_records_only_actual_changes(): void
    {
        $this->iniciarSesionTecnico();
        $ingreso = IngresoTaller::factory()->emitido()->create(['firmado_en' => now()]);
        $servicio = ServicioTaller::factory()->create(['ingreso_id' => $ingreso->id]);
        $urlDiagnostico = route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'diagnostico']);
        $urlPase = route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'pase']);
        $this->get($urlDiagnostico)->assertForbidden();
        $this->get($urlPase)->assertForbidden();

        Livewire::test(Detalle::class, ['ingreso' => $ingreso, 'etapa' => 'servicio'])
            ->call('decidirDiagnostico', 'si')->assertRedirect($urlDiagnostico);
        $this->assertTrue($servicio->refresh()->diagnostico_requerido);
        $this->get(route('taller.atencion.ver', $ingreso))->assertOk()->assertSee('Guardar diagnóstico');
        $this->get($urlPase)->assertForbidden();

        Livewire::test(Detalle::class, ['ingreso' => $ingreso, 'etapa' => 'servicio'])
            ->assertSee('Respuesta registrada: Sí.')->call('decidirDiagnostico', 'no')->assertRedirect($urlPase);
        Livewire::test(Detalle::class, ['ingreso' => $ingreso, 'etapa' => 'servicio'])
            ->call('decidirDiagnostico', 'no')->assertRedirect($urlPase);
        $this->assertFalse($servicio->refresh()->diagnostico_requerido);
        $this->get(route('taller.atencion.ver', $ingreso))->assertOk()->assertSee('Omitido')->assertSee('Emitir pase');
        $this->get($urlDiagnostico)->assertForbidden();

        $eventos = Auditoria::query()->where('modelo', ServicioTaller::class)->orderBy('id')->get();
        $this->assertCount(2, $eventos);
        $this->assertSame(['diagnostico_requerido' => null], $eventos[0]->valores_anteriores);
        $this->assertSame(['diagnostico_requerido' => true], $eventos[0]->valores_nuevos);
        $this->assertSame(['diagnostico_requerido' => true], $eventos[1]->valores_anteriores);
        $this->assertSame(['diagnostico_requerido' => false], $eventos[1]->valores_nuevos);
        Livewire::test(HistorialMovimientosIndex::class)->call('verDetalle', HistorialMovimientosTable::FUENTE_SERVICIOS, $eventos[1]->id)
            ->assertSeeHtmlInOrder(['¿Se realizará un diagnóstico?', 'Anterior', 'Sí', 'Nuevo', 'No']);
    }

    public function test_a_registered_diagnosis_completes_the_step_and_prevents_changing_the_decision(): void
    {
        $this->iniciarSesionTecnico();
        $ingreso = IngresoTaller::factory()->emitido()->create(['firmado_en' => now()]);
        $servicio = ServicioTaller::factory()->create(['ingreso_id' => $ingreso->id]);
        DiagnosticoTaller::factory()->create(['servicio_id' => $servicio->id]);

        $this->get(route('taller.atencion.ver', $ingreso))->assertOk()->assertSee('Emitir pase');
        Livewire::test(Detalle::class, ['ingreso' => $ingreso, 'etapa' => 'servicio'])
            ->call('decidirDiagnostico', 'no')->assertStatus(409);
        $this->assertNull($servicio->refresh()->diagnostico_requerido);
    }

    public function test_saving_the_linked_diagnosis_unlocks_the_exit_pass_and_logs_it_once(): void
    {
        $this->iniciarSesionTecnico();
        $ingreso = IngresoTaller::factory()->emitido()->create(['firmado_en' => now(), 'color' => 'Negro']);
        $servicio = ServicioTaller::factory()->create([
            'ingreso_id' => $ingreso->id,
            'departamento' => 'Catastro',
            'marca' => 'Brother',
            'tecnico_asignado' => 'Técnico de la hoja',
        ]);
        $urlDiagnostico = route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'diagnostico']);
        $urlPase = route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'pase']);
        Livewire::test(Detalle::class, ['ingreso' => $ingreso, 'etapa' => 'servicio'])
            ->call('decidirDiagnostico', 'si')->assertRedirect($urlDiagnostico);

        $this->get($urlDiagnostico)->assertOk()->assertSee('Guardar diagnóstico')->assertSee('Brother')->assertSee('Negro')
            ->assertDontSee('Continuar a Pase de salida');
        $this->get($urlPase)->assertForbidden();
        $primero = Livewire::test(DiagnosticoIndex::class, ['servicioAtencion' => $servicio->refresh()]);
        $reintento = Livewire::test(DiagnosticoIndex::class, ['servicioAtencion' => $servicio]);
        $primero->assertSet('tecnicoId', 'hoja')->call('guardar')->assertHasErrors('descripcionFallo');
        $this->get($urlPase)->assertForbidden();

        $primero->set('descripcionFallo', 'Falla en la alimentación')->set('fecha', '2026-12-11')
            ->call('guardar')->assertHasNoErrors()->assertRedirect($urlPase);
        $this->assertSame('Diagnóstico registrado.', session('toast.message'));
        $this->get($urlPase)->assertOk()->assertSeeHtml("\$dispatch('toast',")->assertSee('Emitir pase');
        $this->get($urlPase)->assertOk()->assertDontSeeHtml("\$dispatch('toast',");
        $reintento->set('descripcionFallo', 'Duplicado')->call('guardar')->assertHasNoErrors()->assertRedirect($urlPase);
        $this->get($urlDiagnostico)->assertOk()->assertSee('Ver diagnóstico')->assertSee('Continuar a Pase de salida');
        $this->get(route('taller.atencion.ver', $ingreso))->assertOk()->assertSee('Emitir pase');

        $diagnostico = DiagnosticoTaller::query()->sole();
        $this->assertSame($servicio->id, $diagnostico->servicio_id);
        $this->assertSame('Falla en la alimentación', $diagnostico->descripcion_fallo);
        $this->assertSame('Técnico de la hoja', $diagnostico->tecnico_asignado);
        $this->assertSame('creacion', Auditoria::query()->where('modelo', DiagnosticoTaller::class)->sole()->accion);
        $this->assertDatabaseEmpty('pases_salida');
    }

    public function test_guided_diagnosis_rejects_an_unsigned_intake_and_a_reversed_decision(): void
    {
        $this->iniciarSesionTecnico();
        $sinFirma = IngresoTaller::factory()->emitido()->create();
        $servicioSinFirma = ServicioTaller::factory()->create([
            'ingreso_id' => $sinFirma->id, 'diagnostico_requerido' => true,
        ]);
        Livewire::test(DiagnosticoIndex::class, ['servicioAtencion' => $servicioSinFirma])->assertForbidden();

        $ingreso = IngresoTaller::factory()->emitido()->create(['firmado_en' => now()]);
        $servicio = ServicioTaller::factory()->create([
            'ingreso_id' => $ingreso->id, 'diagnostico_requerido' => true,
        ]);
        $formulario = Livewire::test(DiagnosticoIndex::class, ['servicioAtencion' => $servicio])
            ->set('descripcionFallo', 'Falla en revisión');
        Livewire::test(Detalle::class, ['ingreso' => $ingreso, 'etapa' => 'servicio'])->call('decidirDiagnostico', 'no');

        $formulario->call('guardar')->assertForbidden();
        Livewire::test(DiagnosticoIndex::class, ['servicioAtencion' => $servicio->refresh()])->assertForbidden();
        $this->assertDatabaseEmpty('diagnosticos_taller');
        $this->assertDatabaseMissing('auditorias', ['modelo' => DiagnosticoTaller::class]);
    }

    #[TestWith(['si'])]
    #[TestWith(['no'])]
    public function test_issuing_the_pass_finishes_both_workflow_paths_and_offers_printing(string $respuesta): void
    {
        $this->iniciarSesionTecnico();
        $ingreso = IngresoTaller::factory()->emitido()->create();
        Storage::fake(RegistrarIngresoTaller::DISCO_FIRMAS)->put('hoja-firmada.pdf', '%PDF-1.4');
        $ingreso->forceFill(['firmado_en' => now(), 'archivo_firmado' => 'hoja-firmada.pdf'])->save();
        $servicio = ServicioTaller::factory()->create([
            'ingreso_id' => $ingreso->id,
            'departamento' => 'Catastro',
            'recibido_por' => 'Ana Flores',
            'marca' => 'Brother',
        ]);
        $urlPase = route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'pase']);
        $urlDocumentos = route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'documentos']);
        $this->get($urlPase)->assertForbidden();
        $this->get($urlDocumentos)->assertForbidden();
        Livewire::test(SalidasIndex::class, ['servicioAtencion' => $servicio])->assertForbidden();
        Livewire::test(Detalle::class, ['ingreso' => $ingreso, 'etapa' => 'servicio'])->call('decidirDiagnostico', $respuesta);
        $servicio->refresh();

        if ($respuesta === 'si') {
            $this->get($urlPase)->assertForbidden();
            Livewire::test(SalidasIndex::class, ['servicioAtencion' => $servicio])->assertForbidden();
            Livewire::test(DiagnosticoIndex::class, ['servicioAtencion' => $servicio])
                ->set('descripcionFallo', 'Falla reparada')->call('guardar')->assertHasNoErrors()->assertRedirect($urlPase);
        }

        $this->get($urlPase)->assertOk()->assertSee('Emitir pase')->assertDontSee('Atención completada.');
        $this->get($urlDocumentos)->assertForbidden();
        $formulario = Livewire::test(SalidasIndex::class, ['servicioAtencion' => $servicio])
            ->assertSet('destino', 'Catastro')->assertSet('responsable', 'Ana Flores');
        $reintento = Livewire::test(SalidasIndex::class, ['servicioAtencion' => $servicio]);
        $formulario->call('guardar')->assertHasErrors('justificacion');
        $this->assertDatabaseEmpty('pases_salida');
        $formulario->set('justificacion', 'Devolución del equipo')->call('guardar')->assertHasNoErrors()->assertRedirect($urlDocumentos);
        $reintento->set('justificacion', 'Otro envío')->call('guardar')->assertHasNoErrors()->assertRedirect($urlDocumentos);

        $pase = PaseSalida::query()->sole();
        $this->assertSame($servicio->id, $pase->servicio_id);
        $this->assertSame($ingreso->id, $pase->ingreso_id);
        $this->assertSame('Devolución del equipo', $pase->justificacion);
        $auditoria = Auditoria::query()->where('modelo', PaseSalida::class)->sole();
        $this->assertSame('creacion', $auditoria->accion);
        $this->assertSame($pase->id, $auditoria->registro_id);
        $impresion = route('taller.salidas.imprimir', $pase);
        $documentos = $this->get(route('taller.atencion.ver', $ingreso))->assertOk()
            ->assertSee('Documentos de la atención')
            ->assertSee($respuesta === 'si' ? 'Registrado' : 'Omitido')
            ->assertSee('Atención completada.')->assertSee($impresion)
            ->assertSeeInOrder(['Imprimir hoja de ingreso', 'Descargar copia firmada', 'Imprimir hoja de servicio', 'Diagnóstico', 'Imprimir pase de salida'])
            ->assertSee(route('taller.ingresos.imprimir', $ingreso))
            ->assertSee(route('taller.ingresos.firmado', $ingreso))
            ->assertSee(route('taller.servicio.imprimir', $servicio))
            ->assertSee('Imprimir pase de salida')->assertDontSee('Emitir pase');
        if ($respuesta === 'si') {
            $documentos->assertSee(route('taller.diagnostico.imprimir', $servicio))->assertSee('Imprimir diagnóstico');
        } else {
            $documentos->assertDontSee(route('taller.diagnostico.imprimir', $servicio))->assertDontSee('Imprimir diagnóstico');
        }
        $this->get($urlPase)->assertOk()->assertSee($pase->folio())->assertSee($urlDocumentos)->assertSee('Ver documentos');
        $this->get(route('taller.atencion.index'))->assertOk()->assertSee('Completada')->assertSee(route('taller.atencion.ver', $ingreso));
        $this->get(route('taller.ingresos.firmado', $ingreso))->assertDownload($ingreso->folio.'-firmado.pdf');
        $this->get($impresion)->assertOk()->assertSee($pase->folio())->assertSee('Imprimir / Guardar como PDF');
    }

    public function test_an_open_exit_pass_form_rechecks_the_diagnosis_decision_when_saving(): void
    {
        $this->iniciarSesionTecnico();
        $sinFirma = IngresoTaller::factory()->emitido()->create();
        $servicioSinFirma = ServicioTaller::factory()->create(['ingreso_id' => $sinFirma->id, 'diagnostico_requerido' => false]);
        Livewire::test(SalidasIndex::class, ['servicioAtencion' => $servicioSinFirma])->assertForbidden();

        $ingreso = IngresoTaller::factory()->emitido()->create(['firmado_en' => now()]);
        $servicio = ServicioTaller::factory()->create(['ingreso_id' => $ingreso->id, 'diagnostico_requerido' => false]);
        $formulario = Livewire::test(SalidasIndex::class, ['servicioAtencion' => $servicio])
            ->set('justificacion', 'Devolución del equipo');
        Livewire::test(Detalle::class, ['ingreso' => $ingreso, 'etapa' => 'servicio'])->call('decidirDiagnostico', 'si');

        $formulario->call('guardar')->assertForbidden();
        $this->assertDatabaseEmpty('pases_salida');
        $this->assertDatabaseMissing('auditorias', ['modelo' => PaseSalida::class]);
    }

    public function test_workshop_list_and_export_show_the_current_stage_and_filter_completed_work(): void
    {
        $this->iniciarSesionTecnico();
        $sinFirma = IngresoTaller::factory()->emitido()->create();
        $sinServicio = IngresoTaller::factory()->emitido()->create(['firmado_en' => now()]);
        $porDiagnosticar = IngresoTaller::factory()->emitido()->create(['firmado_en' => now()]);
        ServicioTaller::factory()->create(['ingreso_id' => $porDiagnosticar->id, 'diagnostico_requerido' => true]);
        $diagnosticado = IngresoTaller::factory()->emitido()->create(['firmado_en' => now()]);
        $hojaDiagnosticada = ServicioTaller::factory()->create(['ingreso_id' => $diagnosticado->id, 'diagnostico_requerido' => true]);
        DiagnosticoTaller::factory()->create(['servicio_id' => $hojaDiagnosticada->id]);
        $sinDiagnostico = IngresoTaller::factory()->emitido()->create(['firmado_en' => now()]);
        ServicioTaller::factory()->create(['ingreso_id' => $sinDiagnostico->id, 'diagnostico_requerido' => false]);
        $completada = IngresoTaller::factory()->emitido()->create(['firmado_en' => now()]);
        $hojaCompletada = ServicioTaller::factory()->create(['ingreso_id' => $completada->id]);
        PaseSalida::factory()->create(['servicio_id' => $hojaCompletada->id]);

        $this->get(route('taller.atencion.index'))->assertOk()
            ->assertSee('Etapa actual')->assertSee('Estado de atención')
            ->assertSee('Mostrando 6 de 6 atenciones')
            ->assertSee($porDiagnosticar->folio)->assertSee($completada->folio);
        $this->get(route('taller.atencion.index', ['estadoAtencion' => 'en_proceso']))->assertOk()
            ->assertSee('Mostrando 5 de 5 atenciones')->assertSee('Estado de atención: En proceso')
            ->assertSee($sinFirma->folio)->assertSee($sinDiagnostico->folio)->assertDontSee($completada->folio);
        $this->get(route('taller.atencion.index', ['estadoAtencion' => 'completadas']))->assertOk()
            ->assertSee('Mostrando 1 de 1 atenciones')->assertSee('Estado de atención: Completadas')
            ->assertSee($completada->folio)->assertDontSee($diagnosticado->folio);
        $this->get(route('taller.atencion.index', ['estadoAtencion' => 'completadas', 'q' => $sinServicio->folio]))->assertOk()
            ->assertSee('Mostrando 0 de 0 atenciones');
        foreach ([1 => $sinFirma, 2 => $sinServicio, 3 => $porDiagnosticar] as $etapa => $ingreso) {
            $this->get(route('taller.atencion.index', ['etapaAtencion' => $etapa]))->assertOk()
                ->assertSee('Mostrando 1 de 1 atenciones')->assertSee($ingreso->folio)->assertDontSee($completada->folio);
        }

        $this->get(route('taller.atencion.index', ['etapaAtencion' => 4]))->assertOk()
            ->assertSee('Mostrando 3 de 3 atenciones')->assertSee('Etapa de atención: Pase de salida')
            ->assertSee($diagnosticado->folio)->assertSee($sinDiagnostico->folio)->assertSee($completada->folio);
        $this->get(route('taller.atencion.index', ['etapaAtencion' => 4, 'estadoAtencion' => 'en_proceso']))->assertOk()
            ->assertSee('Mostrando 2 de 2 atenciones')->assertDontSee($completada->folio);
        $this->get(route('taller.atencion.index', ['etapaAtencion' => 4, 'estadoAtencion' => 'completadas']))->assertOk()
            ->assertSee('Mostrando 1 de 1 atenciones')->assertSee($completada->folio)->assertDontSee($diagnosticado->folio);
        $this->get(route('taller.atencion.index', ['etapaAtencion' => 3, 'estadoAtencion' => 'completadas']))->assertOk()
            ->assertSee('Mostrando 0 de 0 atenciones');

        $exportacion = ['columns' => ['folio', 'estado'], 'format' => 'print', 'sortColumn' => 'estado', 'sortDirection' => 'asc'];
        $this->get(route('taller.atencion.exportar', [...$exportacion, 'estadoAtencion' => 'en_proceso']))->assertOk()
            ->assertSeeInOrder([
                'Etapa actual',
                $sinFirma->folio, 'Ingreso',
                $sinServicio->folio, 'Servicio',
                $porDiagnosticar->folio, 'Diagnóstico',
                $sinDiagnostico->folio, 'Pase de salida',
                $diagnosticado->folio, 'Pase de salida',
            ])
            ->assertDontSee($completada->folio);
        $this->get(route('taller.atencion.exportar', [...$exportacion, 'estadoAtencion' => 'completadas']))->assertOk()
            ->assertSeeInOrder([$completada->folio, 'Completada'])->assertDontSee($porDiagnosticar->folio);
        $this->get(route('taller.atencion.exportar', [...$exportacion, 'etapaAtencion' => 4, 'estadoAtencion' => 'en_proceso']))->assertOk()
            ->assertSee($diagnosticado->folio)->assertSee($sinDiagnostico->folio)->assertDontSee($completada->folio)->assertDontSee($porDiagnosticar->folio);
        $this->getJson(route('taller.atencion.exportar', [...$exportacion, 'etapaAtencion' => 5]))
            ->assertUnprocessable()->assertJsonValidationErrors('etapaAtencion');
        $this->getJson(route('taller.atencion.exportar', [...$exportacion, 'estadoAtencion' => 'inventado']))
            ->assertUnprocessable()->assertJsonValidationErrors('estadoAtencion');
        $this->get(route('taller.ingresos.index'))->assertOk()->assertDontSee('Etapa actual')->assertDontSee('Estado de atención');
    }

    public function test_new_workshop_documents_use_the_current_configuration_and_reprints_keep_the_original(): void
    {
        Storage::fake(RegistrarIngresoTaller::DISCO_FIRMAS);
        $superadmin = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]);
        $tecnico = User::factory()->conRol(User::ROL_TECNICO)->create(['activo' => true]);
        $configuraciones = [
            ['Primer encabezado institucional', 'María López', UploadedFile::fake()->image('original.png', 80, 60)],
            ['Segundo encabezado institucional', 'Carlos Ruiz', UploadedFile::fake()->image('actualizado.png', 60, 40)],
        ];
        $documentos = [];

        foreach ($configuraciones as [$encabezado, $jefe, $logo]) {
            $this->iniciarSesion($superadmin);
            Livewire::test(EditorTaller::class)
                ->set('texto', $encabezado)->set('nombreJefe', $jefe)->set('logo', $logo)
                ->call('guardar')->assertHasNoErrors();

            $this->iniciarSesion($tecnico);
            $documentos[] = $this->emitirDocumentosDeAtencion();
        }

        foreach ($configuraciones as $version => [$encabezado, $jefe, $logo]) {
            [$otroEncabezado, $otroJefe, $otroLogo] = $configuraciones[1 - $version];
            foreach ($documentos[$version] as $ruta => $id) {
                $impresion = $this->get(route($ruta, $id))->assertOk()
                    ->assertSee($encabezado)->assertDontSee($otroEncabezado)
                    ->assertSee('data:image/png;base64,'.base64_encode($logo->get()), false)
                    ->assertDontSee('data:image/png;base64,'.base64_encode($otroLogo->get()), false);
                if ($ruta !== 'taller.ingresos.imprimir') {
                    $impresion->assertSee($jefe)->assertDontSee($otroJefe);
                }
            }
        }

        $this->assertDatabaseCount(EncabezadosEmitidos::TABLA, 2);
    }

    public function test_workshop_configuration_sets_the_next_folio_for_each_document_series(): void
    {
        Storage::fake(RegistrarIngresoTaller::DISCO_FIRMAS);
        $superadmin = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]);
        $tecnico = User::factory()->conRol(User::ROL_TECNICO)->create(['activo' => true]);
        $anterior = ServicioTaller::factory()->create();
        $this->iniciarSesion($superadmin);

        Livewire::test(EditorTaller::class)
            ->set('consecutivos.servicio', '000500')
            ->set('consecutivos.ingreso', '120')
            ->set('consecutivos.pase_salida', '250')
            ->call('guardarConsecutivos')->assertHasNoErrors()
            ->assertSee('Próximo folio 000500')
            ->assertSee('Próximo folio T-0120')
            ->assertSee('Próximo folio PS-000250');

        $this->iniciarSesion($tecnico);
        $primera = $this->emitirDocumentosDeAtencion();
        $segunda = $this->emitirDocumentosDeAtencion();

        $this->iniciarSesion($superadmin);
        Livewire::test(EditorTaller::class)
            ->set('consecutivos.servicio', '800')
            ->set('consecutivos.ingreso', '300')
            ->set('consecutivos.pase_salida', '400')
            ->call('guardarConsecutivos')->assertHasNoErrors();
        $this->iniciarSesion($tecnico);
        $posterior = $this->emitirDocumentosDeAtencion();

        foreach ([
            'taller.ingresos.imprimir' => ['T-0120', 'T-0121', 'T-0300'],
            'taller.servicio.imprimir' => ['000500', '000501', '000800'],
            'taller.diagnostico.imprimir' => ['000500', '000501', '000800'],
            'taller.salidas.imprimir' => ['PS-000250', 'PS-000251', 'PS-000400'],
        ] as $ruta => [$primero, $segundo, $nuevo]) {
            $this->get(route($ruta, $primera[$ruta]))->assertOk()->assertSee($primero)->assertDontSee($nuevo);
            $this->get(route($ruta, $segunda[$ruta]))->assertOk()->assertSee($segundo)->assertDontSee($primero);
            $this->get(route($ruta, $posterior[$ruta]))->assertOk()->assertSee($nuevo)->assertDontSee($primero);
        }
        $this->get(route('taller.servicio.imprimir', $anterior))->assertOk()->assertSee('000001');
        $this->get(route('taller.servicio.exportar', ['format' => 'print', 'buscar' => '000500', 'columns' => ['folio']]))
            ->assertOk()->assertSee('000500')->assertDontSee('000501');
        $this->get(route('taller.salidas.exportar', ['format' => 'print', 'buscar' => 'PS-000250', 'columns' => ['id', 'numero_pase']]))
            ->assertOk()->assertSee('PS-000250')->assertDontSee('PS-000251');
        $this->get(route('reportes.exportar', ['taller.servicios', 'pdf']))->assertOk()->assertSee('000500')->assertSee('000501');
    }

    /** @return array<string, int> */
    private function emitirDocumentosDeAtencion(): array
    {
        $equipo = Equipo::factory()->create();
        Livewire::test(Formulario::class, ['enAtencion' => true])
            ->call('seleccionarEquipo', $equipo->id)->set('datos.entregado_por', 'Ana Flores')
            ->set('datos.condicion_equipo', 'Usado')->set('datos.estado_fisico', 'Bueno')
            ->set('datos.motivo', 'Revisión técnica')->set('datos.autoriza_respaldo', '0')
            ->call('emitir')->assertHasNoErrors();
        $ingreso = IngresoTaller::query()->where('equipo_id', $equipo->id)->sole();

        $pdf = UploadedFile::fake()->createWithContent('hoja.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
        Livewire::test(Formulario::class, ['ingreso' => $ingreso, 'enAtencion' => true])
            ->set('archivo', $pdf)->set('confirmarFirma', true)
            ->call('adjuntarFirma')->assertHasNoErrors();

        Livewire::test(ServicioIndex::class, ['ingresoAtencion' => $ingreso->refresh()])
            ->set('datos.entrega_en', now()->format('Y-m-d\TH:i'))->set('datos.trabajo_realizado', 'Revisión inicial')
            ->call('guardar')->assertHasNoErrors();
        $servicio = $ingreso->servicio()->sole();
        Livewire::test(Detalle::class, ['ingreso' => $ingreso, 'etapa' => 'servicio'])
            ->call('decidirDiagnostico', 'si')->assertHasNoErrors();
        $servicio->refresh();

        Livewire::test(DiagnosticoIndex::class, ['servicioAtencion' => $servicio])
            ->set('descripcionFallo', 'Falla reparada')->call('guardar')->assertHasNoErrors();
        Livewire::test(SalidasIndex::class, ['servicioAtencion' => $servicio])
            ->set('justificacion', 'Devolución del equipo')->call('guardar')->assertHasNoErrors();

        return [
            'taller.ingresos.imprimir' => $ingreso->id,
            'taller.servicio.imprimir' => $servicio->id,
            'taller.diagnostico.imprimir' => $servicio->id,
            'taller.salidas.imprimir' => $servicio->paseSalida()->sole()->id,
        ];
    }

    private function iniciarSesionTecnico(): void
    {
        $usuario = User::factory()->create(['activo' => true]);
        $this->seed(PermissionSeeder::class);
        $usuario->assignRole(Role::findOrCreate('Técnico'));
        $this->iniciarSesion($usuario);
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
