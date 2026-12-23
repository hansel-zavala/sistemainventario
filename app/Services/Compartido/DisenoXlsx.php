<?php

declare(strict_types=1);

namespace App\Services\Compartido;

use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\HeaderFooter;
use OpenSpout\Writer\XLSX\Options\PageMargin;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Writer;

final class DisenoXlsx
{
    private const ALINEACION = ['izquierda' => 'left', 'centro' => 'center', 'derecha' => 'right'];

    public readonly Writer $writer;

    public readonly Style $cabecera;

    /** @var array<int, Style> */
    private array $filas;

    private int $columnas;

    private int $ancho;

    /** @param array<string, mixed> $diseno */
    public function __construct(private readonly array $diseno)
    {
        $this->writer = new Writer($this->opciones());
        $tabla = $diseno['estilo'];
        $lados = $tabla['cuadricula'] ? [Border::LEFT, Border::TOP, Border::RIGHT, Border::BOTTOM] : [Border::BOTTOM];
        $borde = new Border(...array_map(static fn (string $lado): BorderPart => new BorderPart($lado, substr($tabla['borde'], 1), Border::WIDTH_THIN), $lados));
        $base = (new Style)->setBorder($borde)->setShouldWrapText();
        $this->cabecera = (clone $base)->setFontBold()->setFontColor(substr($tabla['texto'], 1))->setBackgroundColor(substr($tabla['fondo'], 1));
        $alterno = $tabla['alterno'] ?? $this->tonoSuave($tabla['fondo']);
        $this->filas = [$base, (clone $base)->setBackgroundColor(substr($alterno, 1))];
    }

    private function tonoSuave(string $color): string
    {
        $canales = str_split(substr($color, 1), 2);

        return '#'.implode('', array_map(static fn (string $hex): string => sprintf('%02X', round(hexdec($hex) * 0.07 + 255 * 0.93)), $canales));
    }

    private function opciones(): Options
    {
        $opciones = new Options;
        $pagina = $this->diseno['pagina'];
        $papel = match ($pagina['papel']) {
            'a4' => PaperSize::A4,
            'oficio' => PaperSize::Folio,
            'legal' => PaperSize::Legal,
            'carta' => PaperSize::Letter,
        };
        $opciones->setPageSetup(new PageSetup(
            $pagina['orientacion'] === 'horizontal' ? PageOrientation::LANDSCAPE : PageOrientation::PORTRAIT,
            $papel, fitToHeight: 0, fitToWidth: 1,
        ));
        $pie = $this->diseno['pie'];
        $numerar = $pie['mostrar'] && $pie['numeracion'];
        // El título predeterminado se imprime sin desplazar las filas de los listados existentes.
        $titulo = ! $this->diseno['tituloPersonalizado'];
        $opciones->setPageMargin(new PageMargin(
            max($pagina['superior'], $titulo ? 12 : 0) / 25.4, $pagina['derecho'] / 25.4,
            max($pagina['inferior'], $numerar ? 6 + $pie['tamano'] / 2 : 0) / 25.4, $pagina['izquierdo'] / 25.4,
            header: 0.1, footer: 0.1,
        ));
        $alineacion = ['izquierda' => 'L', 'centro' => 'C', 'derecha' => 'R'][$pie['alineacion']];
        $opciones->setHeaderFooter(new HeaderFooter(
            oddHeader: $titulo ? htmlspecialchars('&C&B&16&K243746'.str_replace('&', '&&', $this->diseno['titulo']), ENT_XML1) : null,
            oddFooter: $numerar ? htmlspecialchars('&'.$alineacion.'&'.$pie['tamano'].'&K'.substr($pie['color'], 1).'Página &P de &N', ENT_XML1) : null,
        ));

        return $opciones;
    }

    /** @param list<string> $lineas */
    public function iniciar(array $lineas, int $cantidad): void
    {
        $estilo = $this->diseno['encabezado'];
        $logo = $estilo['mostrarLogo'] && $lineas !== [];
        $centro = $estilo['distribucion'] === 'centro';
        $this->columnas = max($cantidad, count($this->diseno['firmantes']), $logo && ! $centro ? 2 : 1);
        $this->ancho = match ($this->columnas) {
            1 => 96, 2 => 48, 3 => 32, default => 26,
        };
        $this->writer->getCurrentSheet()->setColumnWidthForRange($this->ancho, 1, $this->columnas);
        $altoLogo = $logo ? ($estilo['tamanoLogo'] + 8) * 0.75 : 0;
        if ($logo && $centro) {
            $this->writer->addRow((new Row([new StringCell(' ', null)]))->setHeight($altoLogo));
        }
        $inicio = $logo && $estilo['distribucion'] === 'izquierda' ? 1 : 0;
        $fin = $this->columnas - 1 - ($logo && $estilo['distribucion'] === 'derecha' ? 1 : 0);
        foreach ($lineas as $indice => $linea) {
            $formato = (new Style)->setFontColor(substr($estilo['color'], 1))->setFontSize($estilo['tamanoTexto'])
                ->setCellAlignment($centro ? 'center' : 'left')->setShouldWrapText();
            if ($indice === 0 && $estilo['primeraLineaNegrita']) {
                $formato->setFontBold();
            }
            if ($indice === count($lineas) - 1 && $estilo['mostrarLinea']) {
                $grosor = match ($estilo['grosorLinea']) {
                    1 => Border::WIDTH_THIN, 2 => Border::WIDTH_MEDIUM, default => Border::WIDTH_THICK,
                };
                $formato->setBorder(new Border(new BorderPart(Border::BOTTOM, substr($estilo['colorLinea'], 1), $grosor)));
            }
            $this->texto($linea, $formato, $inicio, $fin, $centro ? 0 : $altoLogo / count($lineas));
        }
        if ($this->diseno['tituloPersonalizado']) {
            $titulo = $this->diseno['titulos'];
            $formato = $this->formatoTexto($titulo);
            if ($titulo['negrita']) {
                $formato->setFontBold();
            }
            $this->texto($this->diseno['titulo'], $formato, 0, $this->columnas - 1);
        }
    }

    /** @param array{tamano: int, color: string, alineacion: string} $datos */
    private function formatoTexto(array $datos): Style
    {
        return (new Style)->setFontSize($datos['tamano'])->setFontColor(substr($datos['color'], 1))
            ->setCellAlignment(self::ALINEACION[$datos['alineacion']])->setShouldWrapText();
    }

    private function texto(string $valor, Style $estilo, int $inicio, int $fin, float $minimo = 0): void
    {
        $hoja = $this->writer->getCurrentSheet();
        $numero = $hoja->getWrittenRowCount() + 1;
        if ($fin > $inicio) {
            $this->writer->getOptions()->mergeCells($inicio, $numero, $fin, $numero, $hoja->getIndex());
        }
        $celdas = array_fill(0, $inicio, new StringCell('', null));
        $celdas[] = new StringCell($valor, $estilo);
        $tamano = $estilo->getFontSize();
        $capacidad = max(1, floor(($fin - $inicio + 1) * $this->ancho * 9 / $tamano));
        $lineas = array_sum(array_map(static fn (string $linea): float => max(1, ceil(mb_strlen($linea) / $capacidad)), explode("\n", $valor)));
        $this->writer->addRow((new Row($celdas))->setHeight(min(409, max($minimo, $lineas * $tamano * 1.45))));
    }

    /** @param list<string> $titulos */
    public function columnas(array $titulos): int
    {
        $hoja = $this->writer->getCurrentSheet();
        $numero = $hoja->getWrittenRowCount() + 1;
        $hoja->setSheetView((new SheetView)->setFreezeRow($numero + 1));
        $hoja->setPrintTitleRows('$'.$numero.':$'.$numero);
        $this->writer->addRow(new Row(array_map(fn (string $titulo): StringCell => new StringCell($titulo, $this->cabecera), $titulos)));

        return $numero;
    }

    public function fila(Row $fila, int $indice): void
    {
        $fila->setStyle($this->filas[$indice % 2]);
        $this->writer->addRow($fila);
    }

    public function cerrarContenido(): void
    {
        $firmantes = array_values($this->diseno['firmantes']);
        if ($firmantes !== []) {
            $this->firmas($firmantes);
        }
        $pie = $this->diseno['pie'];
        if (! $pie['mostrar']) {
            return;
        }
        $texto = implode("\n", array_filter([$pie['texto'], implode(' · ', $this->diseno['metadatos'])], 'strlen'));
        if ($texto === '' && ! $pie['mostrarLinea']) {
            return;
        }

        // Las celdas combinadas no ajustan su altura automáticamente y cada fila admite hasta 409 puntos.
        $capacidad = (int) floor($this->ancho * $this->columnas * 9 / $pie['tamano']);
        $maximo = (int) floor(409 / ($pie['tamano'] * 1.45));
        $lineas = [];
        foreach (preg_split('/\R/u', $texto) as $linea) {
            array_push($lineas, ...(mb_str_split($linea, $capacidad) ?: ['']));
        }
        if (count($lineas) <= $maximo) {
            $bloques = [$texto];
        } else {
            $bloques = array_map(static fn (array $grupo): string => implode("\n", $grupo), array_chunk($lineas, $maximo));
        }
        foreach ($bloques as $indice => $bloque) {
            $formato = $this->formatoTexto($pie);
            if ($indice === 0 && $pie['mostrarLinea']) {
                $formato->setBorder(new Border(new BorderPart(Border::TOP, substr($pie['color'], 1), Border::WIDTH_THIN)));
            }
            $this->texto($bloque, $formato, 0, $this->columnas - 1);
        }
    }

    /** @param list<array{nombre: string, cargo: string, responsabilidad: string}> $firmantes */
    private function firmas(array $firmantes): void
    {
        $firmas = $this->diseno['firmas'];
        $this->writer->addRow((new Row([new StringCell(' ', null)]))->setHeight($firmas['espacio'] * 72 / 25.4));
        $cantidad = count($firmantes);
        $ancho = intdiv($this->columnas, $cantidad);
        $alineacion = $cantidad === 1 ? self::ALINEACION[$firmas['alineacion']] : 'center';
        $estilo = (new Style)->setCellAlignment($alineacion)->setCellVerticalAlignment('top')->setShouldWrapText()->setFontSize(11);
        $hoja = $this->writer->getCurrentSheet();
        $numero = $hoja->getWrittenRowCount() + 1;
        $celdas = [];
        $alto = 0;
        foreach ($firmantes as $indice => $firma) {
            $inicio = intdiv($indice * $this->columnas, $cantidad);
            $fin = intdiv(($indice + 1) * $this->columnas, $cantidad) - 1;
            if ($fin > $inicio) {
                $this->writer->getOptions()->mergeCells($inicio, $numero, $fin, $numero, $hoja->getIndex());
            }
            while (count($celdas) < $inicio) {
                $celdas[] = new StringCell('', null);
            }
            $lineas = [str_repeat('_', min(28, $this->ancho - 5)), $firma['nombre'], $firma['cargo']];
            if ($firma['responsabilidad'] !== '') {
                $lineas[] = $firma['responsabilidad'];
            }
            $celdas[] = new StringCell(implode("\n", $lineas), $estilo);
            $alto = max($alto, array_sum(array_map(fn (string $linea): float => ceil(mb_strlen($linea) / ($ancho * $this->ancho * 0.75)), $lineas)) * 17);
        }
        $this->writer->addRow((new Row($celdas))->setHeight(min(409, $alto)));
    }

    /** @param array{logo: string, mime: string} $encabezado */
    public function insertarLogo(string $archivo, array $encabezado): void
    {
        $estilo = $this->diseno['encabezado'];
        if (! $estilo['mostrarLogo']) {
            return;
        }
        $tamano = $estilo['tamanoLogo'];
        $pixeles = $this->ancho * 7;
        $posicion = match ($estilo['distribucion']) {
            'izquierda' => 4,
            'derecha' => $pixeles * $this->columnas - $tamano - 4,
            'centro' => intdiv($pixeles * $this->columnas - $tamano, 2),
        };
        (new LogoExportacionXlsx)->insertar($archivo, $encabezado, $tamano, intdiv($posicion, $pixeles), $posicion % $pixeles);
    }
}
