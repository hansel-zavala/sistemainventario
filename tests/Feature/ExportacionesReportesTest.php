<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Reportes\Generar;
use App\Livewire\Reportes\Historial;
use App\Livewire\Reportes\Index;
use App\Livewire\Reportes\Preferencias;
use App\Models\Auditoria;
use App\Models\Equipo;
use App\Models\IngresoTaller;
use App\Models\ReportHistory;
use App\Models\User;
use App\Services\Compartido\CatalogoExportaciones;
use App\Services\Compartido\DisenoExportaciones;
use App\Services\Compartido\EncabezadoExportacion;
use App\Services\Taller\ConfiguracionTaller;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

class ExportacionesReportesTest extends TestCase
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

    private function iniciarSesion(string $rol = User::ROL_ADMINISTRADOR, ?User $usuario = null): User
    {
        $usuario ??= User::factory()->conRol($rol)->create();
        $this->actingAs($usuario)->withSession(['auth_window' => [
            'user_id' => $usuario->id,
            'expires_at' => now()->addHour()->timestamp,
            'password' => hash('sha256', $usuario->getAuthPassword()),
        ]]);

        return $usuario;
    }

    /** @param list<string> $lineas */
    private function configurarEncabezado(array $lineas, ?UploadedFile $logo = null): void
    {
        $usuario = auth()->user();
        $this->actingAs(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create());
        app(EncabezadoExportacion::class)->guardar($lineas, $logo);
        $this->actingAs($usuario);
    }

    public function test_cada_reporte_conserva_su_titulo_en_impresion_y_excel(): void
    {
        Storage::fake('local');
        config(['reportes.conservar_archivos' => true]);
        $this->iniciarSesion(User::ROL_SUPERADMINISTRADOR);
        $equipo = Equipo::factory()->create();
        IngresoTaller::factory()->emitido()->create(['equipo_id' => $equipo->id]);

        $servicio = app(DisenoExportaciones::class);
        $diseno = $servicio->leer();
        $reportes = array_filter(app(CatalogoExportaciones::class)->todas(), fn (array $item): bool => $item['grupo'] === 'Reportes');
        foreach (array_keys($reportes) as $id) {
            if (! str_starts_with($id, 'reportes.taller.')) {
                $diseno['titulos']['personalizados'][$id] = 'Informe de control '.$id;
            }
        }
        $servicio->guardar($diseno);

        foreach ($reportes as $id => $reporte) {
            $tipo = substr($id, strlen('reportes.'));
            $titulo = $diseno['titulos']['personalizados'][$id] ?? $reporte['titulo'];
            $filtros = $tipo === 'taller.historial' ? ['equipo' => 'inventario:'.$equipo->id] : [];
            $this->get(route('reportes.exportar', [$tipo, 'pdf', 'filtros' => $filtros]))
                ->assertOk()->assertSee($titulo);
            $this->get(route('reportes.exportar', [$tipo, 'excel', 'filtros' => $filtros]))
                ->assertDownload()->streamedContent();

            $zip = new ZipArchive;
            $this->assertTrue($zip->open(Storage::disk('local')->path(ReportHistory::latest('id')->firstOrFail()->file_path)), $tipo);
            try {
                $this->assertStringContainsString($titulo, $zip->getFromName('xl/worksheets/sheet1.xml'), $tipo);
            } finally {
                $zip->close();
            }
        }
    }

    public function test_el_pdf_institucional_conserva_el_original_y_respeta_la_orientacion_explicita(): void
    {
        Storage::fake('local');
        config(['reportes.conservar_archivos' => true]);
        $this->iniciarSesion(User::ROL_SUPERADMINISTRADOR);
        $servicio = app(DisenoExportaciones::class);
        $diseno = $servicio->leer();
        $diseno['pagina']['papel'] = 'a4';
        $diseno['pagina']['orientacion'] = 'vertical';
        $diseno['titulos']['personalizados']['reportes.inventario.equipos'] = 'Resumen institucional de equipos';
        $diseno['tablas']['plantilla'] = 'ejecutivo';
        $diseno['firmas']['activas'] = true;
        $diseno['firmas']['responsables'] = [
            ['activa' => true, 'nombre' => 'Ana López', 'cargo' => 'Dirección', 'responsabilidad' => 'Autorizado por'],
            ['activa' => true, 'nombre' => 'Julio Pérez', 'cargo' => 'Técnico', 'responsabilidad' => ''],
        ];
        $diseno['pie'] = array_replace($diseno['pie'], ['mostrar' => true, 'numeracion' => true, 'texto' => 'Uso institucional', 'usuario' => true]);
        $servicio->guardar($diseno);
        $usuario = $this->iniciarSesion();
        Equipo::factory()->count(45)->create();
        $ruta = route('reportes.exportar', ['inventario.equipos', 'pdf']);
        $opciones = ['firmas' => true, 'columnas' => ['estado']];

        $this->get($ruta.'?'.http_build_query(compact('opciones')))->assertOk()
            ->assertSee('size: 210mm 297mm')->assertSee('counter(pages)')->assertSee('background: #353940')
            ->assertSeeInOrder(['Resumen institucional de equipos', 'Detalle de registros', 'Ana López', 'Julio Pérez', 'Uso institucional', $usuario->name])
            ->assertDontSee('Revisado por');
        $this->get($ruta.'?opciones[orientacion]=horizontal')->assertOk()->assertSee('size: 297mm 210mm');
        $pdf = $this->post($ruta, compact('opciones'))->assertDownload()->streamedContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame(45, ReportHistory::sole()->record_count);

        $this->actingAs(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create());
        $servicio->restablecer();
        $this->iniciarSesion(usuario: $usuario);
        $this->get($ruta)->assertOk()->assertDontSee('Uso institucional')->assertDontSee('Ana López');
        $this->assertSame($pdf, $this->get(route('reportes.original', ReportHistory::sole()->id))->assertDownload()->streamedContent());
    }

    public function test_genera_pdf_real_con_firmas_y_resumen_sin_conservar_original(): void
    {
        $this->iniciarSesion();
        Storage::fake('local');
        Equipo::factory()->create();
        $logo = UploadedFile::fake()->image('logo-reportes.png', 80, 100);
        $this->configurarEncabezado(['Unidad Municipal de Reportes', 'Extensión 42'], $logo);
        $ruta = route('reportes.exportar', ['inventario.equipos', 'pdf']);
        $opciones = ['resumen' => true, 'grafico' => true, 'grupo' => 'estado', 'firmas' => true];
        $this->get($ruta.'?'.http_build_query(['opciones' => $opciones]))->assertOk()
            ->assertSeeInOrder(['Unidad Municipal de Reportes', 'Extensión 42', 'Equipos tecnológicos'])
            ->assertSee('data:image/png;base64,'.base64_encode($logo->get()), false)
            ->assertSee('Revisado por')->assertSee('100%');
        $this->assertDatabaseCount('report_histories', 0);
        $this->assertDatabaseCount('notifications', 0);
        $respuesta = $this->post($ruta, compact('opciones'))->assertOk()->assertDownload();
        $this->assertStringStartsWith('%PDF-', $respuesta->streamedContent());
        $registro = ReportHistory::sole();
        $this->assertStringContainsString($registro->referencia(), auth()->user()->unreadNotifications()->sole()->data['message']);
        $this->assertSame('generado', $registro->status);
        $this->assertSame(1, $registro->record_count);
        $this->assertNull($registro->file_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(1, Auditoria::where('accion', 'reporte_generado')->count());
    }

    public function test_diseno_excel_conserva_los_filtros_y_porcentajes_y_separa_las_firmas_de_los_datos(): void
    {
        Storage::fake('local');
        config(['reportes.conservar_archivos' => true]);
        $this->iniciarSesion(User::ROL_SUPERADMINISTRADOR);
        $servicio = app(DisenoExportaciones::class);
        $diseno = $servicio->leer();
        $diseno['titulos']['personalizados']['reportes.inventario.equipos'] = '=Equipos & accesorios';
        $diseno['encabezado']['mostrarLogo'] = false;
        $diseno['pagina']['papel'] = 'oficio';
        $diseno['pagina']['orientacion'] = 'vertical';
        $diseno['pagina']['izquierdo'] = 20;
        $diseno['tablas']['plantilla'] = 'moderno';
        $diseno['firmas']['activas'] = true;
        $diseno['firmas']['responsables'] = [
            ['activa' => false, 'nombre' => 'Firma oculta', 'cargo' => 'Jefatura', 'responsabilidad' => 'Revisión'],
            ['activa' => true, 'nombre' => 'Ana Pérez', 'cargo' => 'Dirección', 'responsabilidad' => 'Autorizado por'],
        ];
        $diseno['pie'] = array_replace($diseno['pie'], ['mostrar' => true, 'numeracion' => true, 'texto' => 'Uso <interno>', 'filtros' => true]);
        $servicio->guardar($diseno);
        $this->iniciarSesion(User::ROL_TECNICO);
        Equipo::factory()->count(2)->create(['activo' => true]);

        $this->post(route('reportes.exportar', ['inventario.equipos', 'excel']), [
            'filtros' => ['estado' => 'activo'],
            'opciones' => ['resumen' => true, 'grupo' => 'estado', 'columnas' => ['estado']],
        ])->assertDownload()->streamedContent();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('local')->path(ReportHistory::sole()->file_path)));
        try {
            $hoja = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
            $this->assertFalse($zip->locateName('xl/media/encabezado.png'));
            $this->assertSame('portrait', (string) $hoja->pageSetup['orientation']);
            $this->assertSame('14', (string) $hoja->pageSetup['paperSize']);
            $this->assertEqualsWithDelta(20 / 25.4, (float) $hoja->pageMargins['left'], 0.0001);
            $this->assertStringContainsString('Página &P de &N', (string) $hoja->headerFooter->oddFooter);
            $this->assertSame('A5:D7', (string) $hoja->autoFilter['ref']);
            $this->assertSame('A6', (string) $hoja->sheetViews->sheetView->pane['topLeftCell']);
            $this->assertSame('=Equipos & accesorios', (string) $hoja->sheetData->row[3]->c->is->t);
            $this->assertStringNotContainsString('<f>', $hoja->asXML());
            $this->assertStringContainsString('Ana Pérez', $hoja->asXML());
            $this->assertStringNotContainsString('Firma oculta', $hoja->asXML());
            $this->assertStringContainsString('Uso &lt;interno&gt;', $hoja->asXML());
            $this->assertStringContainsString('Estado del registro: Activo', $hoja->asXML());
            $this->assertStringContainsString('16385E', strtoupper($zip->getFromName('xl/styles.xml')));
            $resumen = simplexml_load_string($zip->getFromName('xl/worksheets/sheet2.xml'));
            $this->assertSame('1', (string) $resumen->sheetData->row[1]->c[2]->v);
            $estilos = simplexml_load_string($zip->getFromName('xl/styles.xml'));
            $porcentaje = (int) $resumen->sheetData->row[1]->c[2]['s'];
            $this->assertSame('10', (string) $estilos->cellXfs->xf[$porcentaje]['numFmtId']);
            $this->assertStringContainsString('=Equipos &amp; accesorios', $zip->getFromName('xl/worksheets/sheet3.xml'));
        } finally {
            $zip->close();
        }
    }

    public function test_el_excel_de_solo_resumen_incluye_el_encabezado_personalizado(): void
    {
        $this->iniciarSesion();
        Storage::fake('local');
        config(['reportes.conservar_archivos' => true]);
        Equipo::factory()->create();
        $logo = UploadedFile::fake()->image('logo-reportes.png', 80, 100);
        $this->configurarEncabezado(['Unidad Municipal de Reportes', 'Extensión 42'], $logo);

        $this->post(route('reportes.exportar', ['inventario.equipos', 'excel']), [
            'opciones' => ['resumen' => true, 'detalle' => false, 'grupo' => 'estado'],
        ])->assertDownload()->streamedContent();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('local')->path(ReportHistory::sole()->file_path)));
        try {
            $this->assertStringContainsString('name="Resumen"', $zip->getFromName('xl/workbook.xml'));
            $hoja = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('Unidad Municipal de Reportes', $hoja);
            $this->assertStringContainsString('topLeftCell="A4"', $hoja);
            $this->assertStringContainsString('<drawing r:id="rId_encabezado"/>', $hoja);
            $this->assertSame($logo->get(), $zip->getFromName('xl/media/encabezado.png'));
        } finally {
            $zip->close();
        }
    }

    public function test_reportes_de_taller_usan_su_encabezado_y_conservan_el_excel_original(): void
    {
        $this->iniciarSesion();
        Storage::fake('local');
        config(['reportes.conservar_archivos' => true]);
        $this->configurarEncabezado(['Encabezado general de reportes']);
        $taller = app(ConfiguracionTaller::class);
        $logo = UploadedFile::fake()->image('logo-taller.png', 60, 40);
        $ruta = fn (string $formato): string => route('reportes.exportar', ['taller.servicios', $formato]);

        $this->get($ruta('pdf'))->assertOk()->assertSee('Encabezado general de reportes');
        $taller->guardar(['Encabezado de reportes del taller'], $logo, '');

        $this->get($ruta('pdf'))->assertOk()->assertSee('Encabezado de reportes del taller')
            ->assertSee('data:image/png;base64,'.base64_encode($logo->get()), false)
            ->assertDontSee('Encabezado general de reportes');
        $contenido = $this->post($ruta('excel'))->assertDownload()->streamedContent();
        $registro = ReportHistory::sole();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('local')->path($registro->file_path)));
        try {
            $this->assertStringContainsString('Encabezado de reportes del taller', $zip->getFromName('xl/worksheets/sheet1.xml'));
            $this->assertSame($logo->get(), $zip->getFromName('xl/media/encabezado.png'));
        } finally {
            $zip->close();
        }

        $taller->guardar(['Encabezado vigente del taller'], null, '');
        $this->assertSame($contenido, $this->get(route('reportes.original', $registro->id))->assertDownload()->streamedContent());
        $this->get(route('reportes.exportar', ['inventario.equipos', 'pdf']))->assertOk()
            ->assertSee('Encabezado general de reportes')->assertDontSee('Encabezado vigente del taller');
    }

    public function test_fallo_de_pdf_no_registra_exito_y_las_opciones_invalidas_se_rechazan(): void
    {
        $this->iniciarSesion();
        Storage::fake('local');
        config(['reportes.navegador' => 'inexistente']);
        $ruta = route('reportes.exportar', ['inventario.equipos', 'pdf']);
        $this->post($ruta, ['opciones' => ['columnas' => ['password']]])->assertUnprocessable();
        $this->post($ruta, ['opciones' => ['detalle' => false]])->assertUnprocessable();
        $this->post($ruta)->assertStatus(500)->assertDontSee('REPORTS_BROWSER_PATH');
        $this->assertSame('fallido', ReportHistory::sole()->status);
        $this->assertSame(1, Auditoria::where('accion', 'reporte_fallido')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_preferencias_tiene_su_propia_seccion_en_configuracion(): void
    {
        $this->iniciarSesion();

        $ruta = route('administracion.configuracion.preferencias-reportes');
        $this->get(route('administracion.configuracion'))->assertOk()->assertSee($ruta)->assertDontSeeLivewire(Preferencias::class);
        $this->get(route('perfil.apariencia'))->assertOk()->assertDontSeeLivewire(Preferencias::class);
        $this->get(route('reportes.index'))->assertOk()->assertSee($ruta);
        $this->get($ruta)->assertOk()->assertSeeLivewire(Preferencias::class);
    }

    public function test_preferencias_desde_reportes_respeta_el_permiso_de_acceso(): void
    {
        $usuario = $this->iniciarSesion(User::ROL_TECNICO);

        $ruta = route('reportes.preferencias');
        $this->get(route('reportes.index'))->assertOk()->assertSee($ruta);
        $this->get($ruta)->assertOk()->assertSeeLivewire(Preferencias::class);
        $this->get(route('administracion.configuracion.preferencias-reportes'))->assertForbidden();

        Role::findByName(User::ROL_TECNICO)->revokePermissionTo('reportes.ver');
        $this->iniciarSesion(usuario: $usuario->fresh());
        $this->get($ruta)->assertForbidden();
    }

    public function test_favoritos_y_preferencias_pertenecen_a_la_cuenta_y_respetan_permisos(): void
    {
        $usuario = $this->iniciarSesion(User::ROL_TECNICO);
        Livewire::test(Index::class)->call('favorito', 'inventario.equipos')
            ->assertDispatched('toast', type: 'success', title: 'Agregado a favoritos')
            ->call('favorito', 'inventario.equipos')->assertDispatched('toast', type: 'success', title: 'Quitado de favoritos')
            ->call('favorito', 'inventario.equipos')->set('categoria', 'favoritos')
            ->assertSee('Equipos tecnológicos')->assertDontSee('Inventario de herramientas');
        Livewire::test(Preferencias::class)->set('formato', 'otro')->call('guardar')
            ->assertHasErrors('formato')->assertDispatched('toast', type: 'warning', message: 'Selecciona PDF o Excel.')
            ->set('formato', 'excel')->set('resumen', true)->set('pagina', 25)->call('guardar')->assertHasNoErrors()
            ->assertDispatched('toast', type: 'success', title: 'Preferencias guardadas');
        $this->assertSame(['inventario.equipos'], $usuario->fresh()->report_preferences['favoritos']);
        Livewire::test(Generar::class, ['tipo' => 'inventario.equipos'])->assertSet('opciones.resumen', true);
        $this->iniciarSesion(User::ROL_TECNICO);
        Livewire::test(Index::class)->set('categoria', 'favoritos')->assertSee('No se encontraron reportes.');
        Role::findByName(User::ROL_TECNICO)->revokePermissionTo('inventario.equipos.ver');
        Livewire::actingAs($usuario->fresh())->test(Index::class)->set('categoria', 'favoritos')->assertDontSee('Equipos tecnológicos');
    }

    public function test_la_notificacion_solo_ofrece_el_historial_con_permiso(): void
    {
        $usuario = $this->iniciarSesion(User::ROL_TECNICO);
        $this->get(route('reportes.index'))->assertOk()->assertSeeHtml("item.action === 'reportHistory'");

        Role::findByName(User::ROL_TECNICO)->revokePermissionTo('reportes.historial');
        $this->iniciarSesion(usuario: $usuario->fresh());
        $this->get(route('reportes.index'))->assertOk()->assertDontSeeHtml("item.action === 'reportHistory'");
        $this->get(route('reportes.historial'))->assertForbidden();
    }

    public function test_historial_revalida_acceso_y_descarga_el_original_sin_generar_otra_vez(): void
    {
        $autor = $this->iniciarSesion(User::ROL_TECNICO);
        Storage::fake('local');
        config(['reportes.conservar_archivos' => true]);
        Equipo::factory()->create(['activo' => true]);
        $filtros = ['estado' => 'activo'];
        $opciones = ['resumen' => true, 'grupo' => 'estado', 'grafico' => true, 'columnas' => ['estado']];
        $contenido = $this->post(route('reportes.exportar', ['inventario.equipos', 'excel']), compact('filtros', 'opciones'))->assertDownload()->streamedContent();
        $registro = ReportHistory::sole();
        $this->assertSame('PK', substr($contenido, 0, 2));
        $this->assertArrayHasKey('codigo', $registro->options['columnas']);
        Livewire::test(Index::class)->assertSee('Reportes recientes')->assertSee('Ver parámetros');
        Livewire::test(Historial::class)->set('formato', 'excel')->set('buscar', $registro->referencia())
            ->assertSee($registro->referencia())->call('toggleColumn', 'cantidad')->call('verDetalle', $registro->id)
            ->assertSee('Descargar original')->assertSee('Activo')->call('cerrarDetalle')->set('estado', 'fallido')->assertSee('No se encontraron generaciones.');
        $this->get(route('reportes.generar', ['inventario.equipos', 'repetir' => $registro->id]))->assertOk()->assertSee('parámetros recuperados');
        $url = route('reportes.original', $registro->id);
        $this->configurarEncabezado(['Encabezado actualizado']);
        $this->assertSame($contenido, $this->get($url)->assertDownload()->streamedContent());
        $this->assertDatabaseCount('report_histories', 1);
        $this->assertSame(1, Auditoria::where('accion', 'reporte_descargado')->count());
        $this->iniciarSesion(User::ROL_TECNICO);
        $this->get($url)->assertNotFound();
        $this->get(route('reportes.historial', ['detalle' => $registro->id]))->assertNotFound();
        $this->iniciarSesion();
        $this->get(route('reportes.historial', ['detalle' => $registro->id]))->assertOk()->assertSee($registro->referencia());
        Role::findByName(User::ROL_TECNICO)->revokePermissionTo('inventario.equipos.exportar');
        $this->iniciarSesion(usuario: $autor->fresh());
        $this->get($url)->assertForbidden();
    }

    public function test_resumen_incluye_todas_las_paginas_y_modificar_filtros_invalida_la_consulta(): void
    {
        $this->iniciarSesion();
        Equipo::factory()->count(16)->create(['activo' => true]);
        Livewire::test(Generar::class, ['tipo' => 'inventario.equipos'])->set('opciones.resumen', true)->set('opciones.grupo', 'estado')
            ->set('opciones.grafico', true)->call('consultar')->assertViewHas('resumen', ['Activo' => 16])->assertSee('100.0%')
            ->set('filtros.estado', 'inactivo')->assertSet('aplicados', null)->call('consultar')->assertSee('No se encontraron registros.')
            ->assertDispatched('toast', type: 'info', title: 'Sin resultados');
        $this->assertDatabaseCount('report_histories', 0);
    }
}
