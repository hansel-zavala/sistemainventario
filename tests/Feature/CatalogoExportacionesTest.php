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
