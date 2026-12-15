<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Reportes\CatalogoReportes;
use App\Services\Reportes\ExportarExcel;
use App\Services\Reportes\ReporteExportable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportesExportController extends Controller
{
    public function __invoke(Request $request, CatalogoReportes $catalogo, ExportarExcel $excel, string $tipo, string $formato): Response|StreamedResponse
    {
        $usuario = $request->user();
        $reporte = $catalogo->obtener($usuario, $tipo);
        abort_unless($reporte instanceof ReporteExportable && in_array($formato, $reporte->formatos, true) && $usuario->can('reportes.'.$formato), 403);

        $entrada = $request->query('filtros', []);
        abort_unless(is_array($entrada), 422, 'Filtros inválidos.');
        $fechas = $reporte->historico ? Arr::only($entrada, ['desde', 'hasta']) : [];
        $entrada = array_diff_key($entrada, $fechas);
        $campos = $reporte->filtros(array_filter($entrada, 'is_string'));
        $validador = Validator::make(['filtros' => $entrada, ...$fechas], $reporte->reglas($campos, is_string($fechas['desde'] ?? null) ? $fechas['desde'] : null));
        abort_if($validador->fails(), 422, 'Revisa los filtros del reporte.');

        $filtros = array_filter($validador->validated()['filtros'], static fn (?string $valor): bool => filled($valor));
        abort_unless(in_array($formato, $reporte->formatosPara($filtros), true), 403);
        $resumen = [];
        foreach ($filtros as $clave => $valor) {
            $resumen[$campos[$clave]['etiqueta']] = $campos[$clave]['opciones'][$valor];
        }

        $filtros = [...$filtros, ...array_filter($fechas, 'filled')];
        $filas = $reporte->filas($filtros);
        $datos = [
            'Generado por' => $usuario->name,
            'Fecha de generación' => now()->format('d/m/Y H:i'),
            'Período' => $reporte->periodo($filtros),
            ...$reporte->totales($filtros),
            ...($resumen === [] ? ['Filtros' => 'Sin filtros'] : $resumen),
        ];

        if ($formato === 'excel') {
            return $excel->descargar($reporte, $filas, $datos);
        }

        return response()->view('reportes.imprimir', compact('reporte', 'filas', 'datos'), 200, ['Cache-Control' => 'private, no-store']);
    }
}
