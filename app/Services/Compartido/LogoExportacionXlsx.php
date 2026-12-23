<?php

namespace App\Services\Compartido;

use RuntimeException;
use ZipArchive;

final class LogoExportacionXlsx
{
    private const RELACIONES = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** @param array{logo: string, mime: string} $encabezado */
    public function insertar(string $archivo, array $encabezado, int $tamano, int $columna, int $desplazamiento): void
    {
        $zip = new ZipArchive;
        if ($zip->open($archivo) !== true) {
            throw new RuntimeException('No se pudo abrir la exportación de Excel.');
        }

        $hojaTemporal = tempnam(sys_get_temp_dir(), 'xlsx-sheet-');
        if ($hojaTemporal === false) {
            $zip->close();
            throw new RuntimeException('No se pudo preparar la hoja de Excel.');
        }

        try {
            $imagen = base64_decode($encabezado['logo'], true);
            $medidas = $imagen === false ? false : getimagesizefromstring($imagen);
            if ($medidas === false) {
                throw new RuntimeException('No se pudo leer el logo de la exportación.');
            }

            [$ancho, $alto] = $medidas;
            $escala = $tamano * 9525 / max($ancho, $alto);
            $extension = $encabezado['mime'] === 'image/jpeg' ? 'jpeg' : 'png';
            $relaciones = self::RELACIONES;
            $hoja = 'xl/worksheets/sheet1.xml';
            $relacionesHoja = 'xl/worksheets/_rels/sheet1.xml.rels';
            $this->prepararHoja($zip, $hoja, $hojaTemporal);

            $partes = [
                '[Content_Types].xml' => $this->insertarAntes($zip->getFromName('[Content_Types].xml'), '</Types>',
                    '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>'
                    .'<Override PartName="/xl/media/encabezado.'.$extension.'" ContentType="'.$encabezado['mime'].'"/>'),
                $relacionesHoja => $this->insertarAntes($zip->getFromName($relacionesHoja), '</Relationships>',
                    '<Relationship Id="rId_encabezado" Type="'.$relaciones.'/drawing" Target="../drawings/drawing1.xml"/>'),
                'xl/drawings/drawing1.xml' => $this->dibujo((int) round($ancho * $escala), (int) round($alto * $escala), $columna, $desplazamiento * 9525),
                'xl/drawings/_rels/drawing1.xml.rels' => <<<XML
                    <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                        <Relationship Id="rId_logo" Type="{$relaciones}/image" Target="../media/encabezado.{$extension}"/>
                    </Relationships>
                    XML,
                'xl/media/encabezado.'.$extension => $imagen,
            ];
            foreach ($partes as $ruta => $contenido) {
                if (! $zip->addFromString($ruta, $contenido)) {
                    throw new RuntimeException('No se pudo incorporar el logo en Excel.');
                }
            }

            if (! $zip->addFile($hojaTemporal, $hoja) || ! $zip->close()) {
                throw new RuntimeException('No se pudo guardar el encabezado de Excel.');
            }
        } finally {
            if ($zip->filename !== '') {
                $zip->unchangeAll();
                $zip->close();
            }
            unlink($hojaTemporal);
        }
    }

    private function prepararHoja(ZipArchive $zip, string $hoja, string $destino): void
    {
        $archivo = $zip->statName($hoja);
        $origen = $archivo === false ? false : $zip->getStream($hoja);
        if ($origen === false) {
            throw new RuntimeException('No se pudo leer la hoja de Excel.');
        }

        $salida = fopen($destino, 'wb');
        if ($salida === false) {
            fclose($origen);
            throw new RuntimeException('No se pudo preparar la hoja de Excel.');
        }

        try {
            $inicioFinal = max(0, $archivo['size'] - 4096);
            if ($inicioFinal > 0 && stream_copy_to_stream($origen, $salida, $inicioFinal) !== $inicioFinal) {
                throw new RuntimeException('No se pudo copiar la hoja de Excel.');
            }
            // OpenSpout writes the comments drawing last. The worksheet drawing must precede it.
            $final = $this->insertarAntes(stream_get_contents($origen), '<legacyDrawing ', '<drawing r:id="rId_encabezado"/>');
            if (fwrite($salida, $final) !== strlen($final)) {
                throw new RuntimeException('No se pudo escribir la hoja de Excel.');
            }
        } finally {
            fclose($origen);
            fclose($salida);
        }
    }

    private function insertarAntes(string|false $xml, string $marca, string $fragmento): string
    {
        $posicion = $xml === false ? false : strrpos($xml, $marca);
        if ($posicion === false) {
            throw new RuntimeException('La estructura del archivo de Excel no es compatible.');
        }

        return substr_replace($xml, $fragmento, $posicion, 0);
    }

    private function dibujo(int $ancho, int $alto, int $columna, int $desplazamiento): string
    {
        $relaciones = self::RELACIONES;

        return <<<XML
            <xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing"
                xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="{$relaciones}">
              <xdr:oneCellAnchor>
                <xdr:from><xdr:col>{$columna}</xdr:col><xdr:colOff>{$desplazamiento}</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>38100</xdr:rowOff></xdr:from>
                <xdr:ext cx="{$ancho}" cy="{$alto}"/>
                <xdr:pic>
                  <xdr:nvPicPr><xdr:cNvPr id="1" name="Logo institucional"/><xdr:cNvPicPr/></xdr:nvPicPr>
                  <xdr:blipFill><a:blip r:embed="rId_logo"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>
                  <xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="{$ancho}" cy="{$alto}"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr>
                </xdr:pic>
                <xdr:clientData/>
              </xdr:oneCellAnchor>
            </xdr:wsDr>
            XML;
    }
}
