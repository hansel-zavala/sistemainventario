<?php

namespace Tests\Feature;

use App\Livewire\Administracion\Configuracion\EncabezadoExportacion as Editor;
use App\Models\DiagnosticoTaller;
use App\Models\IngresoTaller;
use App\Models\PaseSalida;
use App\Models\User;
use App\Services\Compartido\CatalogoExportaciones;
use App\Services\Compartido\DisenoExportaciones;
use App\Services\Compartido\EncabezadoExportacion;
use App\Services\Compartido\OpcionesDisenoExportaciones;
use App\Services\Taller\ConfiguracionTaller;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

class EncabezadoExportacionTest extends TestCase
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

    public function test_role_permission_authorizes_the_editor_without_granting_other_configuration_access(): void
    {
        $url = route('administracion.configuracion.encabezado-exportacion');
        $usuario = User::factory()->conRol()->create(['activo' => true]);
        $this->login($usuario);
        $this->get($url)->assertForbidden();
        Livewire::test(Editor::class)->assertForbidden();

        Role::findByName(User::ROL_TECNICO)->givePermissionTo(EncabezadoExportacion::PERMISO);
        $this->actingAs($usuario->fresh());
        $this->get($url)->assertOk()->assertSeeLivewire(Editor::class)
            ->assertSee('próximas exportaciones de Inventario')
            ->assertSee('Movimientos (Entradas, Salidas, Préstamos y Devoluciones)')
            ->assertSee('Catálogos (Categorías, Tipos de equipo, Marcas, Departamentos y Unidades de medida)')
            ->assertSee('e Historial de movimientos.')
            ->assertSee('Taller usa el encabezado general hasta que se guarde uno propio')
            ->assertSee('las exportaciones de Usuarios y Auditoría del sistema.')
            ->assertDontSee('Preferencias de reportes');
        $this->get(route('administracion.configuracion'))->assertForbidden();
    }

    public function test_el_diseno_conserva_el_borrador_hasta_guardar_o_descartar(): void
    {
        $this->login(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]));
        $diseno = app(DisenoExportaciones::class);
        $inicial = $diseno->leer();
        $editor = Livewire::test(Editor::class)
            ->assertSee('Diseño de exportaciones')
            ->assertSeeInOrder(['Encabezado', 'Títulos', 'Pie de página', 'Tablas', 'Firmas', 'Página'])
            ->assertSee('Documento de ejemplo')
            ->call('restablecer')->assertSet('restaurando', false)
            ->set('texto', "Departamento\n\nMunicipalidad")
            ->set('encabezado.distribucion', 'derecha')
            ->set('encabezado.mostrarLogo', false)
            ->set('encabezado.tamanoLogo', 90)
            ->set('encabezado.color', '#184285')
            ->call('guardar')->assertHasNoErrors()->assertDispatched('diseno-sincronizado');
        $guardado = $diseno->leer();
        $this->assertSame(['Departamento', '', 'Municipalidad'], $guardado['encabezado']['lineas']);
        $this->assertSame('derecha', $guardado['encabezado']['distribucion']);
        $this->assertFalse($guardado['encabezado']['mostrarLogo']);
        $editor->call('restablecer')->assertSet('encabezado.mostrarLogo', true);
        $this->assertSame($guardado, $diseno->leer());
        $editor->call('descartar')->assertSet('encabezado.tamanoLogo', 90)
            ->assertSet('texto', "Departamento\n\nMunicipalidad")
            ->set('encabezado.tamanoLogo', 161)->call('guardar')->assertHasErrors('diseno.encabezado.tamanoLogo');
        $this->assertSame($guardado, $diseno->leer());
        $editor->call('restablecer')->call('guardar')->assertHasNoErrors();
        $this->assertSame($inicial, $diseno->leer());
    }

    public function test_distingue_titulos_del_listado_y_reporte_y_conserva_el_pie_al_ocultarlo(): void
    {
        $this->login(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]));
        $servicio = app(DisenoExportaciones::class);
        $inicial = $servicio->leer();
        $editor = Livewire::test(Editor::class)
            ->assertSee('Estilo de los títulos editables')
            ->assertSee('Mostrar pie de página')
            ->set('personalizados.inventario:equipos:exportar', 'Listado de activos')
            ->set('personalizados.reportes:inventario:equipos', ' Informe de activos ')
            ->set('titulos.alineacion', 'derecha')->set('titulos.negrita', false)
            ->set('titulos.tamano', 24)->set('titulos.color', '#427132')
            ->set('pie.mostrar', true)->set('pie.texto', "Municipalidad\nInformática")
            ->set('pie.numeracion', true)->set('pie.fecha', true)->set('pie.hora', true)
            ->set('pie.usuario', true)->set('pie.filtros', true)->set('pie.mostrarLinea', true);
        $this->assertSame($inicial, $servicio->leer());
        $editor->call('guardar')->assertHasNoErrors();
        $guardado = $servicio->leer();
        $this->assertSame('Listado de activos', $guardado['titulos']['personalizados']['inventario.equipos.exportar']);
        $this->assertSame('Informe de activos', $guardado['titulos']['personalizados']['reportes.inventario.equipos']);
        $this->assertSame($inicial['encabezado'], $guardado['encabezado']);
        $this->assertTrue($guardado['pie']['numeracion']);

        Livewire::test(Editor::class)
            ->assertSet('titulos.negrita', false)->assertSet('titulos.tamano', 24)
            ->assertSet('pie.texto', "Municipalidad\nInformática")
            ->call('restablecer')->assertSet('pie.mostrar', false)->assertSet('personalizados.inventario:equipos:exportar', '')
            ->call('descartar')->assertSet('pie.mostrar', true)->assertSet('personalizados.inventario:equipos:exportar', 'Listado de activos')
            ->set('personalizados.inventario:equipos:exportar', '   ')->set('pie.mostrar', false)
            ->call('guardar')->assertHasNoErrors();
        $actual = $servicio->leer();
        $this->assertSame(['reportes.inventario.equipos' => 'Informe de activos'], $actual['titulos']['personalizados']);
        $this->assertSame([...$guardado['pie'], 'mostrar' => false], $actual['pie']);
    }

    public function test_persisten_todos_los_titulos_editables_y_cada_plantilla_al_reabrir_el_editor(): void
    {
        $this->login(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]));
        $titulos = [];
        foreach (app(CatalogoExportaciones::class)->todas() as $id => $documento) {
            if ($documento['grupo'] === 'Taller' || str_starts_with($id, 'reportes.taller.')) {
                continue;
            }

            $titulos[str_replace('.', ':', $id)] = $id.str_repeat('á', 120 - strlen($id));
        }

        $editor = Livewire::test(Editor::class)->set('personalizados', $titulos);
        foreach (array_keys(OpcionesDisenoExportaciones::PLANTILLAS) as $plantilla) {
            $editor->set('plantilla', $plantilla)->call('guardar')->assertHasNoErrors();
            $editor = Livewire::test(Editor::class)->assertSet('plantilla', $plantilla)
                ->assertSet('personalizados', $titulos);
        }
    }

    public function test_excluye_titulos_de_taller_sin_quitar_sus_listados_de_firmas_y_vista_previa(): void
    {
        $this->login(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]));
        Livewire::test(Editor::class)
            ->assertDontSeeHtml('id="titulo-taller:')
            ->assertDontSeeHtml('id="titulo-reportes:taller:')
            ->assertSeeHtml('id="titulo-reportes:departamentos:atenciones"')
            ->assertSeeHtml('value="taller:ingresos:exportar"')
            ->assertSeeHtml('value="taller.ingresos.exportar"')
            ->set('personalizados.taller:ingresos:exportar', 'Título inyectado')
            ->set('personalizados.reportes:taller:servicios', 'Reporte modificado')
            ->set('titulos.color', '#123456')
            ->call('guardar')->assertHasNoErrors();

        $this->assertSame([], app(DisenoExportaciones::class)->leer()['titulos']['personalizados']);
        $this->get(route('taller.ingresos.exportar', ['columns' => ['folio'], 'format' => 'print']))
            ->assertOk()->assertSee('Ingresos de Taller')->assertDontSee('#123456');
        $this->get(route('reportes.exportar', ['taller.servicios', 'pdf']))
            ->assertOk()->assertSee('Hojas de servicio')->assertDontSee('#123456');
    }

    public function test_un_titulo_o_pie_invalido_impide_el_guardado_completo(): void
    {
        $this->login(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]));
        $servicio = app(DisenoExportaciones::class);
        $inicial = $servicio->leer();
        Livewire::test(Editor::class)
            ->set('texto', 'Pendiente')->set('personalizados.inventario:equipos:exportar', str_repeat('a', 121))
            ->call('guardar')->assertHasErrors('diseno.titulos.personalizados.inventario.equipos.exportar')
            ->set('personalizados.inventario:equipos:exportar', 'Equipos')
            ->set('pie.texto', str_repeat('a', 961))->call('guardar')->assertHasErrors('diseno.pie.texto');
        $this->assertSame($inicial, $servicio->leer());
    }

    public function test_guarda_la_plantilla_y_la_pagina_y_permite_revisar_los_valores_iniciales(): void
    {
        $this->login(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]));
        $diseno = app(DisenoExportaciones::class);
        $inicial = $diseno->leer();
        $editor = Livewire::test(Editor::class)
            ->assertSeeInOrder(['Institucional', 'Moderno', 'Minimalista', 'Clásico', 'Ejecutivo', 'Ahorro de tinta'])
            ->assertSee('215.9 × 330.2 mm')->assertSee('215.9 × 355.6 mm')
            ->set('plantilla', 'ahorro-tinta')
            ->set('pagina.papel', 'oficio')->set('pagina.orientacion', 'vertical')
            ->set('pagina.superior', 5)->set('pagina.inferior', 40)
            ->set('pagina.izquierdo', 15)->set('pagina.derecho', 20);
        $this->assertSame($inicial, $diseno->leer());
        $editor->call('guardar')->assertHasNoErrors();
        $guardado = $diseno->leer();
        $this->assertSame(['plantilla' => 'ahorro-tinta'], $guardado['tablas']);
        $this->assertSame(['papel' => 'oficio', 'orientacion' => 'vertical', 'superior' => 5,
            'inferior' => 40, 'izquierdo' => 15, 'derecho' => 20], $guardado['pagina']);

        $editor = Livewire::test(Editor::class)->assertSet('plantilla', 'ahorro-tinta')
            ->assertSet('pagina.papel', 'oficio')->call('restablecer')
            ->assertSet('plantilla', 'institucional')->assertSet('pagina', $inicial['pagina']);
        $this->assertSame($guardado, $diseno->leer());
        $editor->call('descartar')->assertSet('plantilla', 'ahorro-tinta')->assertSet('pagina', $guardado['pagina']);
    }

    public function test_rechaza_plantillas_y_medidas_invalidas_sin_guardar_el_resto_del_documento(): void
    {
        $this->login(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]));
        $diseno = app(DisenoExportaciones::class);
        $inicial = $diseno->leer();
        Livewire::test(Editor::class)->set('texto', 'Cambio pendiente')->set('plantilla', 'personalizada')
            ->set('pagina.papel', 'a3')->set('pagina.orientacion', 'diagonal')
            ->set('pagina.superior', 4)->set('pagina.inferior', 41)->set('pagina.derecho', 12.5)
            ->call('guardar')->assertHasErrors(['diseno.tablas.plantilla', 'diseno.pagina.papel',
                'diseno.pagina.orientacion', 'diseno.pagina.superior', 'diseno.pagina.inferior', 'diseno.pagina.derecho']);
        $this->assertSame($inicial, $diseno->leer());
    }

    public function test_conserva_las_firmas_y_su_seleccion_al_desactivarlas_o_descartar_el_restablecimiento(): void
    {
        $this->login(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]));
        $diseno = app(DisenoExportaciones::class);
        $inicial = $diseno->leer()['firmas'];
        $firmas = [
            'activas' => true,
            'responsables' => [
                ['activa' => true, 'nombre' => 'Ana López', 'cargo' => 'Jefatura', 'responsabilidad' => 'Revisado por'],
                ['activa' => false, 'nombre' => 'Luis Díaz', 'cargo' => 'Técnico', 'responsabilidad' => 'Recibido por'],
            ],
            'alineacion' => 'derecha', 'espacio' => 35, 'todas' => false, 'documentos' => ['inventario.equipos.exportar'],
        ];

        Livewire::test(Editor::class)->assertSee('Agregar firma')->set('firmas', $firmas)
            ->call('guardar')->assertHasNoErrors()->assertDispatched('diseno-sincronizado');
        $this->assertSame($firmas, $diseno->leer()['firmas']);
        Livewire::test(Editor::class)->call('restablecer')->assertSet('firmas', $inicial)
            ->call('descartar')->assertSet('firmas', $firmas)
            ->set('firmas.activas', false)->call('guardar')->assertHasNoErrors();
        $firmas['activas'] = false;
        $this->assertSame($firmas, $diseno->leer()['firmas']);
    }

    public function test_permite_guardar_una_firma_sin_tipo_de_responsabilidad(): void
    {
        $this->login(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]));
        $firma = ['activa' => true, 'nombre' => 'Ana López', 'cargo' => 'Jefatura', 'responsabilidad' => ''];

        Livewire::test(Editor::class)->assertSee('(opcional)')
            ->set('firmas.activas', true)->set('firmas.responsables', [$firma])
            ->call('guardar')->assertHasNoErrors()->assertDispatched('diseno-sincronizado');

        Livewire::test(Editor::class)->assertSet('firmas.responsables', [$firma]);
    }

    public function test_rechaza_firmas_invalidas_y_documentos_con_firmas_propias_sin_guardar(): void
    {
        $this->login(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]));
        $diseno = app(DisenoExportaciones::class);
        $inicial = $diseno->leer();
        $firma = ['activa' => true, 'nombre' => ' ', 'cargo' => str_repeat('a', 121), 'responsabilidad' => str_repeat('a', 121)];

        Livewire::test(Editor::class)->set('firmas.responsables', array_fill(0, 4, $firma))
            ->set('firmas.documentos', ['taller.servicio.imprimir'])->set('firmas.espacio', 61)
            ->call('guardar')->assertHasErrors(['diseno.firmas.responsables', 'diseno.firmas.responsables.0.nombre',
                'diseno.firmas.responsables.0.cargo', 'diseno.firmas.responsables.0.responsabilidad',
                'diseno.firmas.documentos.0', 'diseno.firmas.espacio']);
        $this->assertSame($inicial, $diseno->leer());
    }

    public function test_quitar_el_logo_solo_lo_elimina_al_guardar(): void
    {
        $this->login(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]));
        $configuracion = app(EncabezadoExportacion::class);
        $configuracion->guardar(['Prueba'], UploadedFile::fake()->image('logo.jpg', 40, 80));
        $editor = Livewire::test(Editor::class)->call('quitarLogo')->assertSet('eliminarLogo', true);
        $this->assertTrue($configuracion->leer()['personalizado']);
        $editor->call('descartar')->assertSet('eliminarLogo', false)
            ->call('quitarLogo')->call('guardar')->assertHasNoErrors();
        $this->assertFalse($configuracion->leer()['personalizado']);
    }

    public function test_saving_text_and_logo_updates_inventory_exports_and_rejects_invalid_images(): void
    {
        $usuario = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]);
        $this->login($usuario);
        $logo = UploadedFile::fake()->image('escudo.png', 80, 100);
        $bytes = $logo->get();

        $editor = Livewire::actingAs($usuario)->test(Editor::class)
            ->assertSet('texto', implode("\n", EncabezadoExportacion::LINEAS_INICIALES))
            ->set('texto', "Unidad de Inventario\nMunicipalidad de La Ceiba\nExtensión 283\n=1+1")
            ->set('logo', $logo)->call('guardar')->assertHasNoErrors()->assertSet('logo', null);
        $editor->set('logo', UploadedFile::fake()->createWithContent('escudo.png', 'No es una imagen'))
            ->call('guardar')->assertHasErrors(['logo']);
        $editor->set('logo', null)->set('texto', '')->call('guardar')->assertHasErrors('lineas');

        $parametros = ['columns' => ['numero_inventario']];
        $this->get(route('inventario.equipos.exportar', [...$parametros, 'format' => 'print']))
            ->assertOk()->assertSeeInOrder(['Unidad de Inventario', 'Extensión 283', 'Equipos tecnológicos'])
            ->assertSee('data:image/png;base64,'.base64_encode($bytes), false);
        $csv = $this->get(route('inventario.equipos.exportar', [...$parametros, 'format' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString("Extensión 283\"\n'=1+1\nInventario\n", str_replace("\r\n", "\n", $csv));

        $xlsx = $this->get(route('inventario.equipos.exportar', [...$parametros, 'format' => 'xlsx']))->assertOk()->streamedContent();
        $this->assertXlsxHeader($xlsx, 'Unidad de Inventario', $bytes);

        $editor->set('texto', 'Departamento actualizado')->call('guardar')->assertHasNoErrors();
        $this->get(route('inventario.insumos.exportar', ['columns' => ['nombre'], 'format' => 'print']))
            ->assertOk()->assertSee('Departamento actualizado')->assertSee('data:image/png;base64,'.base64_encode($bytes), false);
        $this->get(route('movimientos.prestamos.exportar', ['columns' => ['destino'], 'format' => 'print']))
            ->assertOk()->assertSeeInOrder(['Departamento actualizado', 'Préstamos de activos'])
            ->assertSee('data:image/png;base64,'.base64_encode($bytes), false);
        $this->get(route('catalogos.categorias.exportar', ['columns' => ['nombre'], 'format' => 'print']))
            ->assertOk()->assertSeeInOrder(['Departamento actualizado', 'Categorías'])
            ->assertSee('data:image/png;base64,'.base64_encode($bytes), false);
        $this->get(route('historial.movimientos.exportar', ['columns' => ['detalle'], 'format' => 'print']))
            ->assertOk()->assertSeeInOrder(['Departamento actualizado', 'Historial de movimientos'])
            ->assertSee('data:image/png;base64,'.base64_encode($bytes), false);
        $this->get(route('administracion.usuarios.exportar', ['columns' => ['name'], 'format' => 'print']))
            ->assertOk()->assertSeeInOrder(['Departamento actualizado', 'Usuarios'])
            ->assertSee('data:image/png;base64,'.base64_encode($bytes), false);
        $this->get(route('administracion.auditorias.exportar', ['columns' => ['fecha'], 'format' => 'print']))
            ->assertOk()->assertSeeInOrder(['Departamento actualizado', 'Auditoría del sistema'])
            ->assertSee('data:image/png;base64,'.base64_encode($bytes), false);

        $ingreso = IngresoTaller::factory()->emitido()->create();
        $diagnostico = DiagnosticoTaller::factory()->create();
        $pase = PaseSalida::factory()->create();
        foreach ([
            'taller.ingresos.imprimir' => $ingreso->id,
            'taller.servicio.imprimir' => $diagnostico->servicio_id,
            'taller.diagnostico.imprimir' => $diagnostico->servicio_id,
            'taller.salidas.imprimir' => $pase->id,
        ] as $ruta => $id) {
            $this->get(route($ruta, $id))->assertOk()->assertSee('Departamento actualizado')
                ->assertSee('data:image/png;base64,'.base64_encode($bytes), false);
        }
    }

    public function test_la_impresion_aplica_el_diseno_por_documento_y_escapa_los_textos(): void
    {
        $this->login(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]));
        $servicio = app(DisenoExportaciones::class);
        $diseno = $servicio->leer();
        $diseno['titulos']['personalizados'] = [
            'inventario.equipos.exportar' => 'Inventario <general>',
        ];
        $diseno['titulos']['color'] = '#123456';
        $diseno['encabezado']['mostrarLogo'] = false;
        $diseno['encabezado']['distribucion'] = 'derecha';
        $diseno['encabezado']['color'] = '#ffff00';
        $diseno['pagina']['papel'] = 'oficio';
        $diseno['pagina']['izquierdo'] = 18;
        $diseno['pie'] = array_replace($diseno['pie'], ['mostrar' => true, 'texto' => 'Uso <interno>', 'filtros' => true]);
        $diseno['firmas']['activas'] = true;
        $diseno['firmas']['todas'] = false;
        $diseno['firmas']['documentos'] = ['inventario.equipos.exportar'];
        $diseno['firmas']['responsables'] = [
            ['activa' => false, 'nombre' => 'Responsable inactivo', 'cargo' => 'Jefatura', 'responsabilidad' => 'Revisión'],
            ['activa' => true, 'nombre' => 'Ana <script>', 'cargo' => 'Dirección', 'responsabilidad' => 'Autorización'],
        ];
        $servicio->guardar($diseno);

        $this->get(route('inventario.equipos.exportar', ['columns' => ['numero_inventario'], 'format' => 'print', 'buscar' => 'PC-12']))
            ->assertOk()->assertSee('size: 330.2mm 215.9mm')->assertSee('margin: 12mm 12mm 12mm 18mm')
            ->assertSee('flex-direction: row-reverse')->assertSee('background: #ffff00; color: #000000')
            ->assertDontSee('data:image/')->assertDontSee('Responsable inactivo')->assertDontSee('Ana <script>', false)
            ->assertSeeInOrder(['Inventario <general>', 'Inventario', 'Ana <script>', 'Uso <interno>', 'Búsqueda: PC-12']);
        $this->get(route('inventario.insumos.exportar', ['columns' => ['nombre'], 'format' => 'print']))
            ->assertOk()->assertSee('Insumos')->assertDontSee('Ana <script>');

        $diseno['firmas']['todas'] = true;
        $servicio->guardar($diseno);
        $this->get(route('taller.ingresos.imprimir', IngresoTaller::factory()->emitido()->create()))
            ->assertOk()->assertSee('Hoja de ingreso del equipo')->assertDontSee('#123456')->assertSee('Firma de quien autoriza')
            ->assertDontSee('Ana <script>')->assertSee('Uso <interno>');
    }

    public function test_workshop_prints_and_table_exports_use_the_workshop_header(): void
    {
        $this->login(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]));
        app(EncabezadoExportacion::class)->guardar(['Encabezado general de prueba'], null);
        $logo = UploadedFile::fake()->image('taller.png', 60, 40);
        app(ConfiguracionTaller::class)->guardar(['Encabezado propio del taller'], $logo, 'Jefatura vigente de prueba');
        $ingreso = IngresoTaller::factory()->emitido()->create();
        $diagnostico = DiagnosticoTaller::factory()->create();
        $pase = PaseSalida::factory()->create();
        $impresos = [
            'taller.ingresos.imprimir' => $ingreso->id,
            'taller.servicio.imprimir' => $diagnostico->servicio_id,
            'taller.diagnostico.imprimir' => $diagnostico->servicio_id,
            'taller.salidas.imprimir' => $pase->id,
        ];

        foreach ($impresos as $ruta => $id) {
            $this->get(route($ruta, $id))->assertOk()
                ->assertSee('Encabezado propio del taller')
                ->assertSee('data:image/png;base64,'.base64_encode($logo->get()), false)
                ->assertDontSee('Encabezado general de prueba')->assertDontSee('Jefatura vigente de prueba');
        }

        foreach (['atencion' => 'folio', 'ingresos' => 'folio', 'servicio' => 'folio', 'diagnostico' => 'id', 'salidas' => 'id'] as $seccion => $columna) {
            $ruta = 'taller.'.$seccion.'.exportar';
            $parametros = ['columns' => [$columna]];
            $this->get(route($ruta, [...$parametros, 'format' => 'print']))->assertOk()
                ->assertSee('Encabezado propio del taller')
                ->assertSee('data:image/png;base64,'.base64_encode($logo->get()), false)
                ->assertDontSee('Encabezado general de prueba');
            $csv = $this->get(route($ruta, [...$parametros, 'format' => 'csv']))->assertDownload()->streamedContent();
            $this->assertStringContainsString('Encabezado propio del taller', $csv, $ruta);
        }

        $this->get(route('inventario.equipos.exportar', ['columns' => ['numero_inventario'], 'format' => 'print']))
            ->assertOk()->assertSee('Encabezado general de prueba')->assertDontSee('Encabezado propio del taller');
        $xlsx = $this->get(route('taller.atencion.exportar', ['columns' => ['folio'], 'format' => 'xlsx']))
            ->assertDownload()->streamedContent();
        $this->assertXlsxHeader($xlsx, 'Encabezado propio del taller', $logo->get());
    }

    public function test_diseno_excel_de_una_columna_distribuye_firmas_y_respeta_el_logo_derecho_sin_modificar_csv(): void
    {
        $this->login(User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]));
        $servicio = app(DisenoExportaciones::class);
        $datos = $servicio->leer();
        $datos['encabezado']['distribucion'] = 'derecha';
        $datos['encabezado']['tamanoLogo'] = 100;
        $datos['titulos']['personalizados']['inventario.equipos.exportar'] = 'Equipos revisados';
        $datos['pie']['mostrar'] = true;
        $datos['pie']['tamano'] = 18;
        $datos['pie']['texto'] = str_repeat("Línea institucional\n", 32).'Cierre del documento';
        $datos['firmas']['activas'] = true;
        $datos['firmas']['todas'] = false;
        $datos['firmas']['documentos'] = ['inventario.equipos.exportar'];
        foreach (['Ana', 'Juan', 'María'] as $nombre) {
            $datos['firmas']['responsables'][] = ['activa' => true, 'nombre' => $nombre, 'cargo' => 'Dirección'];
        }
        $datos['firmas']['responsables'][0]['responsabilidad'] = 'Revisión';
        $servicio->guardar($datos, UploadedFile::fake()->image('logo.png', 100, 50));
        $parametros = ['columns' => ['numero_inventario']];

        $xlsx = $this->get(route('inventario.equipos.exportar', [...$parametros, 'format' => 'xlsx']))->assertDownload()->streamedContent();
        $archivo = tempnam(sys_get_temp_dir(), 'equipos-');
        file_put_contents($archivo, $xlsx);
        $zip = new ZipArchive;
        try {
            $this->assertTrue($zip->open($archivo));
            $dibujo = $zip->getFromName('xl/drawings/drawing1.xml');
            $this->assertStringContainsString('<xdr:col>2</xdr:col>', $dibujo);
            $this->assertStringContainsString('cx="952500" cy="476250"', $dibujo);
            $hoja = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
            $this->assertSame('Equipos revisados', (string) $hoja->sheetData->row[3]->c->is->t);
            $this->assertSame('A5:A5', (string) $hoja->autoFilter['ref']);
            $this->assertCount(3, $hoja->sheetData->row[6]->c);
            $this->assertStringEndsWith("María\nDirección", (string) $hoja->sheetData->row[6]->c[2]->is->t);
            $this->assertSame(32, substr_count($hoja->asXML(), 'Línea institucional'));
            $this->assertStringContainsString('Cierre del documento', (string) $hoja->sheetData->row[9]->c->is->t);
            $this->assertStringContainsString('Sheet1!$5:$5', $zip->getFromName('xl/workbook.xml'));
        } finally {
            $zip->close();
            unlink($archivo);
        }

        $csv = $this->get(route('inventario.equipos.exportar', [...$parametros, 'format' => 'csv']))->assertDownload()->streamedContent();
        $this->assertStringNotContainsString('Equipos revisados', $csv);
        $this->assertStringNotContainsString('Revisión', $csv);
    }

    private function assertXlsxHeader(string $xlsx, string $texto, string $logo): void
    {
        $archivo = tempnam(sys_get_temp_dir(), 'encabezado-test-');
        file_put_contents($archivo, $xlsx);
        $zip = new ZipArchive;
        try {
            $this->assertTrue($zip->open($archivo));
            $this->assertSame($logo, $zip->getFromName('xl/media/encabezado.png'));
            $hoja = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
            $this->assertSame('rId_encabezado', (string) $hoja->drawing->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')->id);
            $this->assertStringContainsString($texto, $hoja->asXML());
        } finally {
            if ($zip->filename !== '') {
                $zip->close();
            }
            unlink($archivo);
        }
    }

    private function login(User $usuario): void
    {
        $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));
    }
}
