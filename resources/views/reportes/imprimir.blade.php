<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $reporte->nombre }} — Municipalidad de La Ceiba</title>
    <style>
        @page {
            size: letter {{ count($reporte->columnas) > 6 ? 'landscape' : 'portrait' }};
            margin: 14mm 11mm 18mm;
            @bottom-left { content: "Municipalidad de La Ceiba · Sistema de Inventario"; font: 8pt Arial; }
            @bottom-right { content: "Página " counter(page) " de " counter(pages); font: 8pt Arial; }
        }
        body { margin: 2rem; font: 10pt Arial, sans-serif; color: #243746; }
        header { display: flex; align-items: center; gap: 1rem; border-bottom: 2px solid #175cba; padding-bottom: 1rem; }
        h1 { font-size: 16pt; margin: .4rem 0 0; }
        dl { display: flex; gap: .5rem 1.5rem; flex-wrap: wrap; }
        dt, dd { display: inline; margin: 0; }
        dt { font-weight: bold; }
        table { width: 100%; border-collapse: collapse; font-size: 9pt; }
        th, td { padding: 5px; border: 1px solid #bccad6; text-align: left; overflow-wrap: anywhere; }
        th { background: #edf3fa; }
        button { padding: .8rem 1rem; cursor: pointer; margin-bottom: 1.5rem; }
        @media print {
            button { display: none; }
            body { margin: 0; }
            table { table-layout: fixed; font-size: 8pt; }
            thead { display: table-header-group; }
            tr, header, footer { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <button type="button" onclick="window.print()">Imprimir / Guardar como PDF</button>
    <header>
        <img src="{{ asset('image/LogoLaCeibaPNG.webp') }}" width="54" alt="Escudo de La Ceiba">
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
    @php($total = 0)
    <table>
        <thead><tr>@foreach ($reporte->columnas as $titulo)<th scope="col">{{ $titulo }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse ($filas as $fila)
                <tr>@foreach ($reporte->columnas as $clave => $titulo)<td>{{ $fila[$clave] ?? 'Sin registrar' }}</td>@endforeach</tr>
                @php($total++)
            @empty
                <tr><td colspan="{{ count($reporte->columnas) }}">No hay registros para los filtros seleccionados.</td></tr>
            @endforelse
        </tbody>
    </table>
    <footer>
        <p><strong>Total de registros</strong> {{ $total }}</p>
        <p>Documento generado por el Sistema de Inventario.</p>
    </footer>
</body>
</html>
