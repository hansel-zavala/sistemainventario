<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} — Exportación</title>
    <style>
        body { font: 12px system-ui, sans-serif; color: #243746; margin: 24px; }
        button { padding: 10px 16px; cursor: pointer; }
        @media print { .print-controls { display: none; } body { margin: 0; } thead { display: table-header-group; } tr { break-inside: avoid; } }
    </style>
    <x-estilos-impresion :diseno="$diseno" />
</head>
<body>
    <div class="print-controls"><button type="button" onclick="window.print()">Imprimir / Guardar como PDF</button></div>
    @if (isset($encabezado))
        <header class="encabezado">
            <x-encabezado-institucional :encabezado="$encabezado" :estilo="$diseno['encabezado']" />
        </header>
    @endif
    <h1>{{ $title }}</h1>
    <p>{{ $dateLabel ?? 'Fecha de registro' }}: {{ $desde ?: 'Sin inicio' }} — {{ $hasta ?: 'Sin límite' }}</p>
    <table>
        <thead><tr>@foreach ($headers as $header)<th scope="col">{{ $header }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse ($rows as $values)
                <tr>@foreach ($values as $value)<td>{{ $value }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($headers) }}">{{ $emptyMessage }}</td></tr>
            @endforelse
        </tbody>
    </table>
    <x-cierre-impresion :diseno="$diseno" />
</body>
</html>
