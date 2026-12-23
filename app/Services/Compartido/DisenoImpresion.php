<?php

declare(strict_types=1);

namespace App\Services\Compartido;

use Illuminate\Support\Str;

final readonly class DisenoImpresion
{
    public function __construct(private DisenoExportaciones $diseno, private CatalogoExportaciones $catalogo) {}

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function para(array $filtros = [], ?string $reporte = null, string $orientacion = 'auto'): array
    {
        $id = $reporte === null ? request()->route()->getName() : 'reportes.'.$reporte;
        $documento = $this->catalogo->todas()[$id];
        $datos = $this->diseno->leer();
        if (CatalogoExportaciones::tituloDeTaller($id)) {
            $datos['titulos'] = OpcionesDisenoExportaciones::INICIALES['titulos'];
        }
        $datos['titulo'] = $datos['titulos']['personalizados'][$id] ?? $documento['titulo'];
        $datos['tituloPersonalizado'] = isset($datos['titulos']['personalizados'][$id])
            || array_replace($datos['titulos'], ['personalizados' => []]) !== OpcionesDisenoExportaciones::INICIALES['titulos'];
        $pagina = $datos['pagina'];
        $papel = OpcionesDisenoExportaciones::PAPELES[$pagina['papel']];
        $horizontal = ($orientacion === 'auto' ? $pagina['orientacion'] : $orientacion) === 'horizontal';
        $datos['ancho'] = $horizontal ? $papel['alto'] : $papel['ancho'];
        $datos['alto'] = $horizontal ? $papel['ancho'] : $papel['alto'];

        $plantilla = OpcionesDisenoExportaciones::PLANTILLAS[$datos['tablas']['plantilla']];
        $plantilla['fondo'] ??= $datos['encabezado']['color'];
        $plantilla['texto'] = $this->contraste($plantilla['fondo']);
        $datos['estilo'] = $plantilla;

        $firmas = $datos['firmas'];
        $aplican = $firmas['activas'] && ! $documento['firmasPropias']
            && ($firmas['todas'] || in_array($id, $firmas['documentos'], true));
        $datos['firmantes'] = $aplican ? array_filter($firmas['responsables'], static fn (array $firma): bool => $firma['activa']) : [];
        $datos['firmasPredeterminadas'] = $firmas === OpcionesDisenoExportaciones::INICIALES['firmas'];

        $pie = $datos['pie'];
        $fecha = now();
        $datos['metadatos'] = array_filter([
            $pie['fecha'] ? $fecha->format('d/m/Y') : null,
            $pie['hora'] ? $fecha->format('H:i') : null,
            $pie['usuario'] ? 'Generado por '.auth()->user()->name : null,
            $pie['filtros'] ? $this->resumirFiltros($filtros) : null,
        ]);

        return $datos;
    }

    /** @param array<string, mixed> $filtros */
    private function resumirFiltros(array $filtros): string
    {
        $resumen = [];
        foreach ($filtros as $clave => $valor) {
            if (! is_scalar($valor) || blank($valor) || in_array($clave, ['format', 'columns', 'sortColumn', 'sortDirection'], true)) {
                continue;
            }
            $nombre = match ($clave) {
                'buscar' => 'Búsqueda',
                'desde' => 'Desde',
                'hasta' => 'Hasta',
                default => ctype_upper(substr($clave, 0, 1)) ? $clave : Str::ucfirst(str_replace('_', ' ', Str::snake($clave, ' '))),
            };
            $resumen[] = $nombre.': '.$valor;
        }

        return $resumen === [] ? 'Sin filtros' : 'Filtros: '.implode(' · ', $resumen);
    }

    private function contraste(string $color): string
    {
        [$rojo, $verde, $azul] = array_map(static function (string $hex): float {
            $valor = hexdec($hex) / 255;

            return $valor <= 0.04045 ? $valor / 12.92 : (($valor + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($color, 1), 2));

        return 0.2126 * $rojo + 0.7152 * $verde + 0.0722 * $azul > 0.179 ? '#000000' : '#ffffff';
    }
}
