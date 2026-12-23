<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Notifications\OperacionCompletada;
use App\Services\Compartido\DisenoImpresion;
use App\Services\Compartido\EncabezadoExportacion;
use App\Services\Reportes\CatalogoReportes;
use App\Services\Reportes\ExportarExcel;
use App\Services\Reportes\ExportarPdf;
use App\Services\Reportes\HistorialReportes;
use App\Services\Reportes\OpcionesReporte;
use App\Services\Reportes\ReporteExportable;
use App\Services\Taller\ConfiguracionTaller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ReportesExportController extends Controller
{
    public function __invoke(
        Request $request,
        CatalogoReportes $catalogo,
        HistorialReportes $historial,
        EncabezadoExportacion $configuracion,
        ConfiguracionTaller $configuracionTaller,
        DisenoImpresion $estilos,
        string $tipo,
        string $formato,
    ): Response|StreamedResponse {
        $usuario = $request->user();
        $reporte = $catalogo->obtener($usuario, $tipo);
        abort_unless($reporte instanceof ReporteExportable && in_array($formato, $reporte->formatos, true) && $usuario->can('reportes.'.$formato), 403);

        $entrada = $request->input('filtros', []);
        $opciones = $request->input('opciones', []);
        abort_unless(is_array($entrada) && is_array($opciones), 422, 'Parámetros inválidos.');
        $opciones = OpcionesReporte::validar($reporte, $opciones);
        $fechas = $reporte->historico ? Arr::only($entrada, ['desde', 'hasta']) : [];
        $entrada = array_diff_key($entrada, $fechas);
        $campos = $reporte->filtros(array_filter($entrada, 'is_string'));
        $validador = Validator::make(['filtros' => $entrada, ...$fechas], $reporte->reglas($campos, is_string($fechas['desde'] ?? null) ? $fechas['desde'] : null));
        abort_if($validador->fails(), 422, 'Revisa los filtros del reporte.');

        $filtros = array_filter($validador->validated()['filtros'], static fn (?string $valor): bool => filled($valor));
        abort_unless(in_array($formato, $reporte->formatosPara($filtros), true), 403);
        $etiquetas = [];
        foreach ($filtros as $clave => $valor) {
            $etiquetas[$campos[$clave]['etiqueta']] = $campos[$clave]['opciones'][$valor];
        }
        $filtros = [...$filtros, ...array_filter($fechas, 'filled')];
        $impresion = $formato === 'pdf' && $request->isMethod('get');
        $opciones['super'] = $tipo === 'administrativos.usuarios' && $usuario->esSuperadministradorActivo();
        $opciones['parametros'] = $etiquetas;
        $registro = $impresion ? null : $historial->iniciar($usuario, $reporte, $formato, $filtros, $opciones);
        $disco = Storage::disk('local');
        $ruta = 'reportes/'.Str::uuid().'.'.($formato === 'pdf' ? 'pdf' : 'xlsx');
        $temporal = null;
        try {
            $encabezado = $reporte->categoria === 'taller'
                ? $configuracionTaller->encabezado()
                : $configuracion->leer();
            $temporal = tmpfile();
            if (! $temporal) {
                throw new RuntimeException('No se pudo reservar espacio temporal.');
            }
            $total = 0;
            foreach ($reporte->filas($filtros) as $fila) {
                $linea = json_encode($fila, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)."\n";
                if (fwrite($temporal, $linea) !== strlen($linea)) {
                    throw new RuntimeException('No se pudo completar la consulta temporal.');
                }
                $total++;
            }
            $grupos = $opciones['resumen'] ? OpcionesReporte::resumen($this->leer($temporal), $opciones) : [];
            $filas = $this->leer($temporal);
            $datos = [
                'Identificador' => $registro?->referencia() ?? 'Vista de impresión',
                'Generado por' => $usuario->name,
                'Fecha de generación' => now()->format('d/m/Y H:i'),
                'Período' => $reporte->periodo($filtros),
                ...$reporte->totales($filtros),
                ...($etiquetas === [] ? ['Filtros' => 'Sin filtros'] : $etiquetas),
                'Total de registros' => $total,
            ];
            if (! $impresion) {
                $disco->makeDirectory('reportes');
            }
            $diseno = $estilos->para([...$etiquetas, ...$fechas], $tipo, $formato === 'pdf' ? $opciones['orientacion'] : 'auto');
            if ($formato === 'excel') {
                app(ExportarExcel::class)->generar($disco->path($ruta), $reporte, $filas, $datos, $opciones, $grupos, $encabezado, $diseno);
            } else {
                $html = view('reportes.imprimir', compact('reporte', 'filas', 'datos', 'opciones', 'grupos', 'impresion', 'encabezado', 'diseno'))->render();
                if ($impresion) {
                    return response($html, 200, ['Cache-Control' => 'private, no-store']);
                }
                app(ExportarPdf::class)->generar($html, $disco->path($ruta));
            }
            if (! $disco->exists($ruta) || ! $disco->size($ruta)) {
                throw new RuntimeException('El archivo generado está vacío.');
            }
            $conservar = config('reportes.conservar_archivos');
            $respuesta = response()->streamDownload(static function () use ($disco, $ruta, $conservar): void {
                try {
                    readfile($disco->path($ruta));
                } finally {
                    if (! $conservar) {
                        $disco->delete($ruta);
                    }
                }
            }, $tipo.'-'.$registro->referencia().'.'.$registro->extension(), [
                'Content-Type' => $formato === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store',
            ]);
            $historial->terminar($registro, $total, $conservar ? $ruta : null);
            OperacionCompletada::registrar($usuario, 'Reporte generado', 'Se generó el reporte '.$registro->referencia().' en formato '.strtoupper($registro->extension()).'.');

            return $respuesta;
        } catch (Throwable $error) {
            report($error);
            $disco->delete($ruta);
            if ($registro) {
                $historial->terminar($registro->fresh(), null);
            }

            return response('No se pudo generar el reporte. Vuelve a intentarlo.', 500);
        } finally {
            if (is_resource($temporal)) {
                fclose($temporal);
            }
        }
    }

    /** @param resource $archivo
     * @return iterable<array<string,string|float|int|null>>
     */
    private function leer($archivo): iterable
    {
        rewind($archivo);
        while (($linea = fgets($archivo)) !== false) {
            yield json_decode($linea, true, flags: JSON_THROW_ON_ERROR);
        }
    }

    public function original(Request $request, int $id, CatalogoReportes $catalogo, HistorialReportes $historial): StreamedResponse
    {
        $usuario = $request->user();
        $registro = $historial->obtener($usuario, $id);
        $reporte = $catalogo->obtener($usuario, $registro->report_type);
        abort_unless($historial->descargable($registro, $reporte, $usuario), 403);
        $respuesta = Storage::disk('local')->download($registro->file_path, $registro->referencia().'.'.$registro->extension(), ['Cache-Control' => 'private, no-store']);
        $historial->auditar($registro, 'reporte_descargado');

        return $respuesta;
    }
}
