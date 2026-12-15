<?php

declare(strict_types=1);

namespace App\Services\Reportes;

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
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportarExcel
{
    /**
     * @param  iterable<array<string, string|int|float|null>>  $filas
     * @param  array<string, string|int>  $datos
     */
    public function descargar(Reporte $reporte, iterable $filas, array $datos): StreamedResponse
    {
        return response()->streamDownload(function () use ($reporte, $filas, $datos): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            try {
                $encabezado = (new Style)->setFontBold()->setBackgroundColor('DCEAF8');
                $hoja = $writer->getCurrentSheet()->setName('Detalle');
                $hoja->setSheetView((new SheetView)->setFreezeRow(2));
                $hoja->setColumnWidthForRange(24, 1, count($reporte->columnas));
                $writer->addRow(new Row(array_map(static fn (string $titulo): StringCell => new StringCell($titulo, $encabezado), array_values($reporte->columnas))));
                $total = 0;
                foreach ($filas as $fila) {
                    $celdas = [];
                    foreach ($reporte->columnas as $clave => $titulo) {
                        $celdas[] = $this->celda($clave, $fila[$clave] ?? null);
                    }
                    $writer->addRow(new Row($celdas));
                    $total++;
                }
                $hoja->setAutoFilter(new AutoFilter(0, 1, count($reporte->columnas) - 1, $total + 1));

                $resumen = $writer->addNewSheetAndMakeItCurrent()->setName('Información');
                $resumen->setColumnWidth(30, 1);
                $resumen->setColumnWidth(62, 2);
                foreach ([
                    'Institución' => 'Municipalidad de La Ceiba',
                    'Departamento' => 'Departamento de Informática',
                    'Sistema' => 'Sistema de Inventario',
                    'Reporte' => $reporte->nombre,
                    ...$datos,
                    'Total de registros' => $total,
                ] as $campo => $valor) {
                    $writer->addRow(new Row([new StringCell($campo, $encabezado), $this->celda('', $valor)]));
                }
            } finally {
                $writer->close();
            }
        }, $reporte->clave.'-'.now()->format('Y-m-d-His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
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
