@props(['diseno'])
@php
    $pagina = $diseno['pagina'];
    $pie = $diseno['pie'];
    $encabezado = $diseno['encabezado'];
    $titulo = $diseno['titulos'];
    $tabla = $diseno['estilo'];
    $alineaciones = ['izquierda' => 'left', 'centro' => 'center', 'derecha' => 'right'];
    $posiciones = ['izquierda' => 'flex-start', 'centro' => 'center', 'derecha' => 'flex-end'];
    $numerar = $pie['mostrar'] && $pie['numeracion'];
    $inferior = $numerar ? max($pagina['inferior'], ceil($pie['tamano'] * 0.5 + 4)) : $pagina['inferior'];
@endphp
<style>
    @page {
        size: {{ $diseno['ancho'] }}mm {{ $diseno['alto'] }}mm;
        margin: {{ $pagina['superior'] }}mm {{ $pagina['derecho'] }}mm {{ $inferior }}mm {{ $pagina['izquierdo'] }}mm;
        @if ($numerar)
            @bottom-{{ $alineaciones[$pie['alineacion']] }} {
                content: "Página " counter(page) " de " counter(pages);
                font: {{ $pie['tamano'] }}pt Arial, sans-serif;
                color: {{ $pie['color'] }};
            }
        @endif
    }
    body { print-color-adjust: exact; overflow-wrap: anywhere; }
    body header {
        display: flex; align-items: center; gap: 12px; flex-wrap: wrap;
        padding-bottom: 10px; break-inside: avoid;
        border-bottom: {{ $encabezado['mostrarLinea'] ? $encabezado['grosorLinea'].'px solid '.$encabezado['colorLinea'] : 'none' }};
    }
    .institucion-impresa {
        flex: 1 1 60%; min-width: 0; display: flex; align-items: center; gap: 12px;
        flex-direction: {{ ['izquierda' => 'row', 'centro' => 'column', 'derecha' => 'row-reverse'][$encabezado['distribucion']] }};
        text-align: {{ $encabezado['distribucion'] === 'centro' ? 'center' : 'left' }};
        font-size: {{ $encabezado['tamanoTexto'] }}pt; color: {{ $encabezado['color'] }};
    }
    .institucion-impresa img { flex-shrink: 0; object-fit: contain; width: {{ $encabezado['tamanoLogo'] }}px; height: {{ $encabezado['tamanoLogo'] }}px; }
    .institucion-impresa > div { flex: 1; min-width: 0; max-width: 100%; }
    body h1 {
        break-after: avoid; text-transform: none;
        color: {{ $titulo['color'] }}; text-align: {{ $alineaciones[$titulo['alineacion']] }};
        font-size: {{ $titulo['tamano'] }}pt; font-weight: {{ $titulo['negrita'] ? 'bold' : 'normal' }};
    }
    table { width: 100%; border-collapse: collapse; }
    body th, body td {
        text-align: left; overflow-wrap: anywhere;
        padding: {{ $diseno['tablas']['plantilla'] === 'moderno' ? '0.85em' : '0.55em' }};
        border: none;
        {{ $tabla['cuadricula'] ? 'border' : 'border-bottom' }}: 1px solid {{ $tabla['borde'] }};
    }
    body th { background: {{ $tabla['fondo'] }}; color: {{ $tabla['texto'] }}; }
    tbody tr:nth-child(even) { background: {{ $tabla['alterno'] ?? 'color-mix(in srgb, '.$tabla['fondo'].' 7%, white)' }}; }
    @if ($diseno['tablas']['plantilla'] === 'ahorro-tinta')
        table { color: black; }
    @endif
    .firmas-institucionales {
        display: flex; gap: 4mm; text-align: center; break-inside: avoid;
        padding-top: {{ $diseno['firmas']['espacio'] }}mm;
        justify-content: {{ count($diseno['firmantes']) === 1 ? $posiciones[$diseno['firmas']['alineacion']] : 'space-around' }};
    }
    .firmas-institucionales > div { width: 33.33%; min-width: 0; border-top: 1px solid; padding-top: 2mm; }
    .pie-institucional {
        margin-top: 5mm; padding-top: 2mm; break-inside: avoid; white-space: pre-wrap;
        color: {{ $pie['color'] }}; font-size: {{ $pie['tamano'] }}pt;
        text-align: {{ $alineaciones[$pie['alineacion']] }};
        border-top: {{ $pie['mostrarLinea'] ? '1px solid currentColor' : 'none' }};
    }
    @media print {
        table { table-layout: fixed; }
        thead { display: table-header-group; }
        tr, .firmas { break-inside: avoid; }
    }
</style>
