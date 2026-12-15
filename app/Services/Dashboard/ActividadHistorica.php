<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Models\MovimientoInventario;
use App\Models\Prestamo;
use App\Models\PrestamoDetalle;
use App\Models\PrestamoDevolucion;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class ActividadHistorica
{
    public const PERIODOS = [
        'semana' => 'Esta semana',
        'mes' => 'Este mes',
        'ultimos_tres_meses' => 'Últimos tres meses',
        'ultimos_seis_meses' => 'Últimos seis meses',
        'anio' => 'Este año',
    ];

    /**
     * @param  list<string>  $graficos
     * @return array{desde: string, hasta: string, etiquetas: list<string>, series: array<string, array<string, list<int>>|null>}
     */
    public function consultar(string $periodo, array $graficos): array
    {
        $hoy = today()->toImmutable()->locale('es');
        $inicio = match ($periodo) {
            'semana' => $hoy->startOfWeek(1),
            'mes' => $hoy->startOfMonth(),
            'ultimos_tres_meses' => $hoy->startOfMonth()->subMonths(2),
            'ultimos_seis_meses' => $hoy->startOfMonth()->subMonths(5),
            'anio' => $hoy->startOfYear(),
            default => abort(422),
        };
        $diario = in_array($periodo, ['semana', 'mes'], true);
        $etiquetas = [];
        for ($fecha = $inicio; $fecha <= $hoy; $fecha = $diario ? $fecha->addDay() : $fecha->addMonth()) {
            $etiquetas[$fecha->format($diario ? 'Y-m-d' : 'Y-m')] = $fecha->isoFormat($diario ? 'D MMM' : 'MMM YY');
        }

        $series = [];
        foreach ($graficos as $grafico) {
            $nombres = match ($grafico) {
                'movimientos' => ['entrada', 'salida'],
                'prestamos' => ['prestamo', 'devolucion'],
            };
            $valores = array_fill_keys($nombres, array_fill_keys(array_keys($etiquetas), 0));
            try {
                $rango = [$inicio, $hoy->endOfDay()];
                $consulta = $grafico === 'movimientos' ? $this->movimientos($rango) : $this->prestamos($rango);
                $grupo = $diario ? 'DATE(fecha)' : 'SUBSTR(fecha, 1, 7)';
                $filas = DB::query()->fromSub($consulta, 'operaciones')
                    ->selectRaw("tipo, $grupo as periodo, COUNT(*) as cantidad")
                    ->groupBy('tipo')->groupByRaw($grupo)->get();

                foreach ($filas as $fila) {
                    $valores[$fila->tipo][$fila->periodo] = (int) $fila->cantidad;
                }
                $series[$grafico] = array_map('array_values', $valores);
            } catch (QueryException $error) {
                report($error);
                $series[$grafico] = null;
            }
        }

        return [
            'desde' => $inicio->toDateString(), 'hasta' => $hoy->toDateString(),
            'etiquetas' => array_values($etiquetas), 'series' => $series,
        ];
    }

    /** @param array{0: \DateTimeInterface, 1: \DateTimeInterface} $rango */
    private function movimientos(array $rango): Builder
    {
        return MovimientoInventario::query()->whereIn('tipo', ['entrada', 'salida'])
            ->whereBetween('fecha_movimiento', $rango)->has('detalles')
            ->select('tipo', 'fecha_movimiento as fecha')->toBase();
    }

    /** @param array{0: \DateTimeInterface, 1: \DateTimeInterface} $rango */
    private function prestamos(array $rango): Builder
    {
        $prestamos = Prestamo::query()->whereBetween('fecha_prestamo', $rango)->has('detalles')
            ->selectRaw("'prestamo' as tipo, fecha_prestamo as fecha")->toBase();

        $entregas = PrestamoDevolucion::query()
            ->join('prestamo_detalles as detalle', 'detalle.id', '=', 'prestamo_devoluciones.prestamo_detalle_id')
            ->whereBetween('prestamo_devoluciones.fecha_devolucion', $rango)
            ->select('detalle.prestamo_id', 'prestamo_devoluciones.fecha_devolucion', 'prestamo_devoluciones.recibido_por')->toBase();
        $historicas = PrestamoDetalle::query()->where('estado', 'devuelto')->doesntHave('devoluciones')
            ->whereBetween('fecha_devolucion', $rango)->select('prestamo_id', 'fecha_devolucion', 'recibido_por')->toBase();

        // A single submission shares its timestamp and receiver across all returned items.
        $devoluciones = DB::query()->fromSub($entregas->union($historicas), 'entregas')
            ->selectRaw("'devolucion' as tipo, fecha_devolucion as fecha");

        return $prestamos->unionAll($devoluciones);
    }
}
