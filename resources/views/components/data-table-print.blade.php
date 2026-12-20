<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} — Exportación</title>
    <style>
        body { font: 12px system-ui, sans-serif; color: #243746; margin: 24px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #d7dde5; text-align: left; padding: 8px; overflow-wrap: anywhere; }
        th { background: #f4f6f9; }
        button { padding: 10px 16px; cursor: pointer; }
        .encabezado { display: flex; align-items: center; gap: 12px; margin-block: 12px 20px; break-inside: avoid; }
        .encabezado img { width: 54px; height: 54px; object-fit: contain; flex-shrink: 0; }
        .encabezado p { margin: 0; overflow-wrap: anywhere; }
        @page { size: landscape; margin: 12mm; }
        @media print { .print-controls { display: none; } body { margin: 0; } thead { display: table-header-group; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    <div class="print-controls"><button type="button" onclick="window.print()">Imprimir / Guardar como PDF</button></div>
    @if (isset($encabezado))
        <header class="encabezado">
            <img src="{{ $encabezado['imagen'] }}" alt="" width="54" height="54">
            <div>
                @foreach ($encabezado['lineas'] as $linea)
                    <p>@if ($loop->first)<strong>{{ $linea }}</strong>@else{{ $linea }}@endif</p>
                @endforeach
            </div>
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
</body>
</html>
