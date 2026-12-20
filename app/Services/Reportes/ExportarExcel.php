<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use App\Services\Compartido\LogoExportacionXlsx;
use DateTimeImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

final class ExportarExcel
{
    /**
     * @param  iterable<array<string, string|int|float|null>>  $filas
     * @param  array<string, string|int>  $datos
     * @param  array{lineas: list<string>, logo: string, mime: string}  $encabezadoInstitucional
     */
    public function generar(string $destino, Reporte $reporte, iterable $filas, array $datos, array $opciones, array $grupos, array $encabezadoInstitucional): void
    {
        $writer = new Writer;
        $writer->openToFile($destino);
        try {
            $encabezado = (new Style)->setFontBold()->setBackgroundColor('DCEAF8');
            $columnas = $opciones['columnas'];
            $lineas = $encabezadoInstitucional['lineas'];
            $altura = max(16, 42 / count($lineas));
            foreach ($lineas as $linea) {
                $writer->addRow((new Row([new StringCell('', null), new StringCell($linea, null)]))->setHeight($altura));
            }
            $filaColumnas = count($lineas) + 1;
            if ($opciones['detalle']) {
                $hoja = $writer->getCurrentSheet()->setName('Detalle');
                $hoja->setSheetView((new SheetView)->setFreezeRow($filaColumnas + 1));
                foreach (array_values($columnas) as $indice => $titulo) {
                    $hoja->setColumnWidth(max(24, mb_strlen($titulo) + 5), $indice + 1);
                }
                $writer->addRow(new Row(array_map(static fn (string $titulo): StringCell => new StringCell($titulo, $encabezado), array_values($columnas))));
                $total = 0;
                foreach ($filas as $fila) {
                    $celdas = [];
                    foreach ($columnas as $clave => $titulo) {
                        $celdas[] = $this->celda($clave, $fila[$clave] ?? null);
                    }
                    $writer->addRow(new Row($celdas));
                    $total++;
                }
                $hoja->setAutoFilter(new AutoFilter(0, $filaColumnas, count($columnas) - 1, $total + $filaColumnas));
            }
            if ($opciones['resumen']) {
                $agrupacion = ($opciones['detalle'] ? $writer->addNewSheetAndMakeItCurrent() : $writer->getCurrentSheet())->setName('Resumen');
                $agrupacion->setSheetView((new SheetView)->setFreezeRow($opciones['detalle'] ? 2 : $filaColumnas + 1));
                $agrupacion->setColumnWidthForRange(38, 1, 3);
                $writer->addRow(new Row([new StringCell($reporte->columnas[$opciones['grupo']], $encabezado), new StringCell('Registros', $encabezado), new StringCell('Participación', $encabezado)]));
                $suma = array_sum($grupos);
                foreach ($grupos as $nombre => $cantidad) {
                    $writer->addRow(new Row([new StringCell((string) $nombre, null), new NumericCell($cantidad, null), new NumericCell($cantidad / $suma, (new Style)->setFormat('0.00%'))]));
                }
            }

            $resumen = $writer->addNewSheetAndMakeItCurrent()->setName('Información');
            $resumen->setColumnWidth(30, 1);
            $resumen->setColumnWidth(62, 2);
            foreach ([
                'Sistema' => 'Sistema de Inventario',
                'Reporte' => $reporte->nombre,
                ...$datos,
            ] as $campo => $valor) {
                $writer->addRow(new Row([new StringCell($campo, $encabezado), $this->celda('', $valor)]));
            }
        } finally {
            $writer->close();
        }

        app(LogoExportacionXlsx::class)->insertar($destino, $encabezadoInstitucional);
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
