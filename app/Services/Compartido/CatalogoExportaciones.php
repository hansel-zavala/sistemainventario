<?php

declare(strict_types=1);

namespace App\Services\Compartido;

use App\Services\Reportes\ReporteAdministrativo;
use App\Services\Reportes\ReporteDepartamento;
use App\Services\Reportes\ReporteInventario;
use App\Services\Reportes\ReporteMovimiento;
use App\Services\Reportes\ReporteTaller;

final class CatalogoExportaciones
{
    private const LISTADOS = [
        'Inventario' => [
            'inventario.equipos.exportar' => 'Equipos tecnológicos',
            'inventario.herramientas.exportar' => 'Herramientas',
            'inventario.insumos.exportar' => 'Insumos',
            'inventario.tintas.exportar' => 'Tintas',
            'inventario.tintas.recargas.exportar' => 'Recargas de tinta',
        ],
        'Movimientos' => [
            'movimientos.entradas.exportar' => 'Entradas de inventario',
            'movimientos.salidas.exportar' => 'Salidas de inventario',
            'movimientos.prestamos.exportar' => 'Préstamos de activos',
            'movimientos.devoluciones.exportar' => 'Devoluciones de activos',
            'historial.movimientos.exportar' => 'Historial de movimientos',
        ],
        'Taller' => [
            'taller.ingresos.exportar' => 'Ingresos de Taller',
            'taller.atencion.exportar' => 'Atención de Taller',
            'taller.servicio.exportar' => 'Hojas de servicio',
            'taller.diagnostico.exportar' => 'Diagnósticos de Taller',
            'taller.salidas.exportar' => 'Pases de salida',
        ],
        'Catálogos' => [
            'catalogos.categorias.exportar' => 'Categorías',
            'catalogos.tipos-equipo.exportar' => 'Tipos de equipo',
            'catalogos.marcas.exportar' => 'Marcas',
            'catalogos.departamentos.exportar' => 'Departamentos',
            'catalogos.unidades-medida.exportar' => 'Unidades de medida',
        ],
        'Administración' => [
            'administracion.usuarios.exportar' => 'Usuarios',
            'administracion.auditorias.exportar' => 'Auditoría del sistema',
        ],
    ];

    private const DOCUMENTOS = [
        'Movimientos' => [
            'movimientos.prestamos.imprimir' => 'Constancia de préstamo y compromiso de devolución',
        ],
        'Taller' => [
            'taller.ingresos.imprimir' => 'Hoja de ingreso del equipo',
            'taller.servicio.imprimir' => 'Hoja de servicio',
            'taller.diagnostico.imprimir' => 'Diagnóstico técnico',
            'taller.salidas.imprimir' => 'Pase de salida',
        ],
    ];

    public static function tituloDeTaller(string $id): bool
    {
        return str_starts_with($id, 'taller.') || str_starts_with($id, 'reportes.taller.');
    }

    /**
     * @return array{documentos: array<string, string>, listados: array<string, string>, reportes: array<string, string>}
     */
    public function titulosInicialesTaller(): array
    {
        $reportes = [];
        foreach (ReporteTaller::titulos() as $clave => $titulo) {
            $id = 'reportes.'.$clave;
            if (self::tituloDeTaller($id)) {
                $reportes[$id] = $titulo;
            }
        }

        return [
            'documentos' => self::DOCUMENTOS['Taller'],
            'listados' => self::LISTADOS['Taller'],
            'reportes' => $reportes,
        ];
    }

    /**
     * Los formatos indican capacidad del documento. La autorización se comprueba al exportar.
     *
     * @return array<string, array{grupo: string, titulo: string, formatos: list<string>, firmasPropias: bool}>
     */
    public function todas(): array
    {
        $exportaciones = [];
        foreach (self::LISTADOS as $grupo => $listados) {
            foreach ($listados as $id => $titulo) {
                $exportaciones[$id] = [
                    'grupo' => $grupo, 'titulo' => $titulo,
                    'formatos' => ['xlsx', 'csv', 'print'], 'firmasPropias' => false,
                ];
            }
        }

        foreach (self::DOCUMENTOS as $grupo => $documentos) {
            foreach ($documentos as $id => $titulo) {
                $exportaciones[$id] = [
                    'grupo' => $grupo, 'titulo' => $titulo,
                    'formatos' => ['print'], 'firmasPropias' => true,
                ];
            }
        }

        $reportes = [
            ...ReporteInventario::titulos(), ...ReporteMovimiento::titulos(),
            ...ReporteTaller::titulos(), ...ReporteDepartamento::titulos(),
            ...ReporteAdministrativo::titulos(),
        ];
        foreach ($reportes as $clave => $titulo) {
            $exportaciones['reportes.'.$clave] = [
                'grupo' => 'Reportes', 'titulo' => $titulo,
                'formatos' => ['pdf', 'excel', 'print'], 'firmasPropias' => false,
            ];
        }

        return $exportaciones;
    }
}
