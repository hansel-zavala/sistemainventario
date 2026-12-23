<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use App\Services\Compartido\DisenoXlsx;
use DateTimeImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;

final class ExportarExcel
{
    /**
     * @param  iterable<array<string, string|int|float|null>>  $filas
     * @param  array<string, string|int>  $datos
     * @param  array{lineas: list<string>, logo: string, mime: string}  $encabezadoInstitucional
     * @param  array<string, mixed>  $diseno
     */
    public function generar(string $destino, Reporte $reporte, iterable $filas, array $datos, array $opciones, array $grupos, array $encabezadoInstitucional, array $diseno): void
    {
        $excel = new DisenoXlsx($diseno);
        $writer = $excel->writer;
        $writer->openToFile($destino);
        try {
            $columnas = $opciones['columnas'];
            $excel->iniciar($encabezadoInstitucional['lineas'], $opciones['detalle'] ? count($columnas) : 3);
            if ($opciones['detalle']) {
                $hoja = $writer->getCurrentSheet()->setName('Detalle');
                $filaColumnas = $excel->columnas(array_values($columnas));
                $total = 0;
                foreach ($filas as $fila) {
                    $celdas = [];
                    foreach ($columnas as $clave => $titulo) {
                        $celdas[] = $this->celda($clave, $fila[$clave] ?? null);
                    }
                    $excel->fila(new Row($celdas), $total++);
                }
                $hoja->setAutoFilter(new AutoFilter(0, $filaColumnas, count($columnas) - 1, $total + $filaColumnas));
                $excel->cerrarContenido();
            }
            if ($opciones['resumen']) {
                $agrupacion = ($opciones['detalle'] ? $writer->addNewSheetAndMakeItCurrent() : $writer->getCurrentSheet())->setName('Resumen');
                if ($opciones['detalle']) {
                    $agrupacion->setColumnWidthForRange(38, 1, 3);
                }
                $excel->columnas([$reporte->columnas[$opciones['grupo']], 'Registros', 'Participación']);
                $suma = array_sum($grupos);
                $indice = 0;
                foreach ($grupos as $nombre => $cantidad) {
                    $excel->fila(new Row([new StringCell((string) $nombre, null), new NumericCell($cantidad, null), new NumericCell($cantidad / $suma, (new Style)->setFormat('0.00%'))]), $indice++);
                }
                if (! $opciones['detalle']) {
                    $excel->cerrarContenido();
                }
            }

            $resumen = $writer->addNewSheetAndMakeItCurrent()->setName('Información');
            $resumen->setColumnWidth(30, 1);
            $resumen->setColumnWidth(62, 2);
            foreach ([
                'Sistema' => 'Sistema de Inventario',
                'Reporte' => $diseno['titulo'],
                ...$datos,
            ] as $campo => $valor) {
                $writer->addRow(new Row([new StringCell($campo, $excel->cabecera), $this->celda('', $valor)]));
            }
        } finally {
            $writer->close();
        }

        $excel->insertarLogo($destino, $encabezadoInstitucional);
    }

    private function celda(string $clave, string|int|float|null $valor): Cell
    {
        if (is_float($valor) || is_int($valor)) {
            return in_array($clave, ['abierta', 'consumo', 'nivel_anterior', 'nivel_posterior'], true)
                ? new NumericCell($valor / 100, (new Style)->setFormat('0.00%'))
                : new NumericCell($valor, null);
        }
        if (in_array($clave, ['fecha', 'recepcion', 'entrega', 'fecha_diagnostico'], true) && $valor !== null) {
            if (strlen($valor) === 10 && ($dia = DateTimeImmutable::createFromFormat('!d/m/Y', $valor))) {
                return new DateTimeCell($dia, (new Style)->setFormat('dd/mm/yyyy'));
            }
            if (strlen($valor) === 19 && ($instante = DateTimeImmutable::createFromFormat('!d/m/Y H:i:s', $valor))) {
                return new DateTimeCell($instante, (new Style)->setFormat('dd/mm/yyyy hh:mm:ss'));
            }
            $fecha = DateTimeImmutable::createFromFormat('!d/m/Y H:i', $valor);
            if ($fecha !== false) {
                return new DateTimeCell($fecha, (new Style)->setFormat('dd/mm/yyyy hh:mm'));
            }
        }

        return new StringCell($valor ?? 'Sin registrar', null);
    }
}
