<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'; script-src 'unsafe-inline'">
    <title>{{ $reporte->nombre }} — Municipalidad de La Ceiba</title>
    @php
        $columnas = $opciones['columnas'];
        $horizontal = $opciones['orientacion'] === 'horizontal' || ($opciones['orientacion'] === 'auto' && count($columnas) > 6);
    @endphp
    <style>
        @page {
            size: letter {{ $horizontal ? 'landscape' : 'portrait' }};
            margin: 13mm 10mm 17mm;
            @bottom-left { content: "Municipalidad de La Ceiba · {{ $datos['Identificador'] }}"; font: 8pt Arial; }
            @bottom-right { content: "Página " counter(page) " de " counter(pages); font: 8pt Arial; }
        }
        body { margin: 2rem; font: 10pt Arial, sans-serif; color: #243746; print-color-adjust: exact; }
        header { display:flex; align-items:center; gap:1rem; border-bottom:2px solid #175cba; padding-bottom:12px; }
        h1 { font-size:16pt; margin:.4rem 0 0; }
        h2 { font-size:11pt; break-after:avoid; }
        dl { display:flex; gap:6px 18px; flex-wrap:wrap; font-size:9pt; }
        dt, dd { display:inline; margin:0; }
        dt { font-weight:bold; }
        table { width:100%; border-collapse:collapse; font-size:9pt; }
        th, td { padding:4px; border:1px solid #bccad6; text-align:left; overflow-wrap:anywhere; }
        th { background:#edf3fa; }
        .barra { background:#35689a; display:inline-block; height:7px; }
        .firmas { display:flex; gap:20px; text-align:center; padding-top:54px; }
        .firmas span { flex:1; border-top:1px solid; padding:6px; }
        button { padding:.8rem 1rem; cursor:pointer; margin-bottom:1.5rem; }
        @media print {
            button { display:none; }
            body { margin:0; }
            table { table-layout:fixed; font-size:8pt; }
            thead { display:table-header-group; }
            tr, header, footer { break-inside:avoid; }
        }
    </style>
</head>
<body>
    @if ($impresion)
        <button type="button" onclick="window.print()">Imprimir / Guardar como PDF</button>
    @endif
    <header>
        <img src="data:image/webp;base64,{{ base64_encode(file_get_contents(public_path('image/LogoLaCeibaPNG.webp'))) }}" width="54" alt="Escudo de La Ceiba">
        <div>
            <strong>Municipalidad de La Ceiba</strong><br>
            Departamento de Informática · Sistema de Inventario
            <h1>{{ $reporte->nombre }}</h1>
        </div>
    </header>
    <dl>
        @foreach ($datos as $etiqueta => $valor)
            <div><dt>{{ $etiqueta }}</dt> <dd>{{ $valor }}</dd></div>
        @endforeach
    </dl>
    @if ($grupos)
        <h2>Resumen por {{ $reporte->columnas[$opciones['grupo']] }}</h2>
        <table>
            <thead><tr><th>Grupo</th><th>Registros</th><th>Participación</th></tr></thead>
            <tbody>
                @foreach ($grupos as $nombre => $cantidad)
                    @php($porcentaje = round(100 * $cantidad / $datos['Total de registros'], 2))
                    <tr><td>{{ $nombre }}</td><td>{{ $cantidad }}</td>
                        <td>@if ($opciones['grafico'])<span class="barra" style="width:{{ $porcentaje * .70 }}%"></span>@endif {{ $porcentaje }}%</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
    @if ($opciones['detalle'])
        <h2>Detalle de registros</h2>
        @if (count($columnas) > ($horizontal ? 11 : 7))
            <table>
                <thead><tr><th style="width:14%">Registro</th><th>Datos del registro</th></tr></thead>
                <tbody>
                    @foreach ($filas as $fila)
                        <tr><td>{{ $loop->iteration }}</td><td><dl>
                            @foreach ($columnas as $clave => $titulo)
                                <div><dt>{{ $titulo }}</dt> <dd>{{ $fila[$clave] ?? 'Sin registrar' }}</dd></div>
                            @endforeach
                        </dl></td></tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <table>
                <thead><tr>@foreach ($columnas as $titulo)<th scope="col">{{ $titulo }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse ($filas as $fila)
                        <tr>@foreach ($columnas as $clave => $titulo)<td>{{ $fila[$clave] ?? 'Sin registrar' }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="{{ count($columnas) }}">No hay registros para los filtros seleccionados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        @endif
    @endif
    <footer>
        @if ($opciones['firmas'])
            <div class="firmas"><span>Elaborado por</span><span>Revisado por</span><span>Jefatura del Departamento de Informática</span></div>
        @endif
        <p>Documento generado por el Sistema de Inventario.</p>
    </footer>
</body>
</html>
