<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Compartido\CatalogoExportaciones;
use App\Services\Reportes\CatalogoReportes;
use App\Services\Reportes\ReporteExportable;
use Tests\TestCase;

class CatalogoExportacionesTest extends TestCase
{
    public function test_cubre_las_rutas_de_listados_y_documentos_y_distingue_sus_formatos(): void
    {
        $catalogo = (new CatalogoExportaciones)->todas();
        $rutas = [];
        foreach (app('router')->getRoutes() as $ruta) {
            $nombre = $ruta->getName() ?? '';
            if ($nombre === 'reportes.exportar' || ! preg_match('/\.(exportar|imprimir)$/', $nombre)) {
                continue;
            }

            $rutas[] = $nombre;
            $this->assertArrayHasKey($nombre, $catalogo);
            $this->assertNotEmpty($catalogo[$nombre]['titulo']);
            $this->assertSame(str_ends_with($nombre, '.imprimir') ? ['print'] : ['xlsx', 'csv', 'print'], $catalogo[$nombre]['formatos'], $nombre);
        }

        $this->assertEqualsCanonicalizing($rutas, array_keys(array_filter($catalogo, fn (array $item): bool => $item['grupo'] !== 'Reportes')));
        $this->assertSame('Ingresos de Taller', $catalogo['taller.ingresos.exportar']['titulo']);
        $this->assertSame('Atención de Taller', $catalogo['taller.atencion.exportar']['titulo']);
        $this->assertSame('Hoja de servicio', $catalogo['taller.servicio.imprimir']['titulo']);
        $this->assertTrue($catalogo['taller.servicio.imprimir']['firmasPropias']);
        $this->assertFalse($catalogo['taller.servicio.exportar']['firmasPropias']);
    }

    public function test_los_titulos_iniciales_de_taller_tienen_identificadores_independientes_y_formatos_validos(): void
    {
        $catalogo = new CatalogoExportaciones;
        $grupos = $catalogo->titulosInicialesTaller();
        $this->assertSame([
            'documentos' => [
                'taller.ingresos.imprimir' => 'Hoja de ingreso del equipo',
                'taller.servicio.imprimir' => 'Hoja de servicio',
                'taller.diagnostico.imprimir' => 'Diagnóstico técnico',
                'taller.salidas.imprimir' => 'Pase de salida',
            ],
            'listados' => [
                'taller.ingresos.exportar' => 'Ingresos de Taller',
                'taller.atencion.exportar' => 'Atención de Taller',
                'taller.servicio.exportar' => 'Hojas de servicio',
                'taller.diagnostico.exportar' => 'Diagnósticos de Taller',
                'taller.salidas.exportar' => 'Pases de salida',
            ],
            'reportes' => [
                'reportes.taller.ingresos' => 'Ingresos de taller',
                'reportes.taller.servicios' => 'Hojas de servicio',
                'reportes.taller.diagnosticos' => 'Diagnósticos técnicos',
                'reportes.taller.pendientes' => 'Atenciones pendientes',
                'reportes.taller.historial' => 'Historial técnico por equipo',
                'reportes.taller.tecnicos' => 'Atenciones por técnico',
            ],
        ], $grupos);

        $taller = array_filter($catalogo->todas(), CatalogoExportaciones::tituloDeTaller(...), ARRAY_FILTER_USE_KEY);
        $formatos = [
            'documentos' => ['print'],
            'listados' => ['xlsx', 'csv', 'print'],
            'reportes' => ['pdf', 'excel', 'print'],
        ];
        foreach ($grupos as $grupo => $titulos) {
            foreach ($titulos as $id => $titulo) {
                $this->assertArrayHasKey($id, $taller);
                $this->assertSame($titulo, $taller[$id]['titulo'], $id);
                $this->assertSame($formatos[$grupo], $taller[$id]['formatos'], $id);
                $this->assertSame($grupo === 'documentos', $taller[$id]['firmasPropias'], $id);
                unset($taller[$id]);
            }
        }
        $this->assertSame([], $taller);
    }

    public function test_incluye_cada_reporte_exportable_con_su_titulo_sin_requerir_sesion(): void
    {
        $catalogo = (new CatalogoExportaciones)->todas();
        $usuario = $this->createStub(User::class);
        $usuario->method('can')->willReturn(true);
        $usuario->method('puedeAdministrarSistema')->willReturn(true);

        $esperados = [];
        foreach ((new CatalogoReportes)->disponibles($usuario) as $reporte) {
            if ($reporte instanceof ReporteExportable) {
                $esperados['reportes.'.$reporte->clave] = $reporte->nombre;
            }
        }

        $reportes = array_filter($catalogo, fn (array $item): bool => $item['grupo'] === 'Reportes');
        $this->assertEquals($esperados, array_map(fn (array $item): string => $item['titulo'], $reportes));
        $this->assertSame(['pdf', 'excel', 'print'], $reportes['reportes.inventario.equipos']['formatos']);
        $this->assertSame('Equipos tecnológicos', $catalogo['inventario.equipos.exportar']['titulo']);
        $this->assertSame('Equipos tecnológicos', $reportes['reportes.inventario.equipos']['titulo']);
    }
}
