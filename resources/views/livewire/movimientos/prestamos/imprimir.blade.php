<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Préstamo #{{ $prestamo->id }} · Municipalidad de La Ceiba</title>
    <style>
        @page { size: letter portrait; margin: 15mm; }
        body { max-width: 780px; margin: 24px auto; padding: 0 18px; color: #17232d; font: 11pt/1.4 "Segoe UI", sans-serif; overflow-wrap: anywhere; }
        button { padding: 10px 16px; margin-bottom: 24px; cursor: pointer; }
        header { display: flex; align-items: center; gap: 14px; padding-bottom: 12px; border-bottom: 2px solid; }
        header img { object-fit: contain; }
        header b { margin-left: auto; font-size: 14pt; }
        h1 { font-size: 17pt; margin: 18px 0; }
        h2 { font-size: 12pt; margin: 18px 0 6px; break-after: avoid; }
        dl, .firmas { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 12px 28px; }
        dt { font-size: 9pt; color: #3b4a56; }
        dd { margin: 0; font-weight: 600; }
        table { border-collapse: collapse; width: 100%; font-size: 10pt; table-layout: fixed; }
        th, td { text-align: left; vertical-align: top; padding: 7px; border-bottom: 1px solid #aeb8c0; }
        th { border-top: 1px solid; }
        th:first-child { width: 43%; }
        th:last-child { width: 19%; }
        tr, .compromiso, dl > div { break-inside: avoid; }
        .firmas { text-align: center; padding-top: 56px; }
        .firmas div { border-top: 1px solid; padding-top: 6px; }
        .firmas span { display: block; margin-top: 10px; }
        @media print { button { display: none; } body { margin: 0; padding: 0; max-width: none; } }
    </style>
</head>
<body>
    <button type="button" onclick="window.print()">Imprimir / Guardar como PDF</button>
    <header>
        <img src="{{ asset('image/LogoLaCeibaPNG.webp') }}" alt="Escudo de La Ceiba" width="56" height="60">
        <div><strong>Municipalidad de La Ceiba</strong><br>Departamento de Informática<br>informatica@alcaldialaceiba.hn</div>
        <b>Préstamo #{{ $prestamo->id }}</b>
    </header>
    <main>
        <h1>Constancia de préstamo y compromiso de devolución</h1>
        <dl>
            <div><dt>Persona que recibe</dt><dd>{{ $prestamo->persona_recibe }}</dd></div>
            <div><dt>Departamento destino</dt><dd>{{ $prestamo->departamentoDestino->nombre }}</dd></div>
            <div><dt>Fecha de registro</dt><dd>{{ $prestamo->fecha_prestamo->format('d/m/Y h:i A') }}</dd></div>
            <div><dt>Fecha límite de devolución</dt><dd>{{ $prestamo->fecha_prevista_devolucion->format('d/m/Y h:i A') }}</dd></div>
        </dl>
        <h2>Artículos en préstamo</h2>
        <table>
            <thead><tr><th>Descripción</th><th>Inventario o código / Serie</th><th>Cantidad</th></tr></thead>
            <tbody>
                @foreach ($prestamo->detalles as $detalle)
                    @php
                        $activo = \App\Services\Movimientos\Prestamos\PrestamosTable::asset($detalle);
                        $cantidad = rtrim(rtrim($detalle->cantidad_prestada, '0'), '.');
                        $unidad = $detalle->herramienta?->unidadMedida;
                    @endphp
                    <tr>
                        <td>{{ $activo['articulo'] }}</td>
                        <td>{{ $activo['codigo'] ?: 'Sin código' }}
                            @if ($detalle->equipo?->numero_serie)
                                <br>Serie {{ $detalle->equipo->numero_serie }}
                            @endif
                        </td>
                        <td>{{ $cantidad }} {{ $cantidad === '1' ? ($unidad?->nombre_singular ?? 'unidad') : ($unidad?->nombre_plural ?? 'unidades') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if (filled($prestamo->observaciones))
            <h2>Observaciones</h2>
            <div style="white-space: pre-wrap">{{ $prestamo->observaciones }}</div>
        @endif
        <section class="compromiso">
            <h2>Compromiso de devolución · Préstamo #{{ $prestamo->id }}</h2>
            <p>Yo, <strong>{{ $prestamo->persona_recibe }}</strong>, me comprometo a cuidar los artículos descritos,
                utilizarlos para labores institucionales y devolverlos al Departamento de Informática a más tardar
                el <strong>{{ $prestamo->fecha_prevista_devolucion->format('d/m/Y') }} a las {{ $prestamo->fecha_prevista_devolucion->format('h:i A') }}</strong>,
                con todos sus accesorios y en las condiciones en que los recibí. Informaré de inmediato cualquier daño o pérdida.</p>
            <p>La jefatura de Informática autoriza la entrega de los artículos en las condiciones indicadas.</p>
            <div class="firmas">
                <div><strong>Firma de quien recibe</strong><span>{{ $prestamo->persona_recibe }}</span></div>
                <div><strong>Firma del jefe de Informática</strong><span>Nombre _________________________</span></div>
            </div>
        </section>
        <p><small>Registrado por {{ $prestamo->usuario->name }}</small></p>
    </main>
</body>
</html>
