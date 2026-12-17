<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pase de salida {{ $pase->folio() }} | Municipalidad de La Ceiba</title>
    <style>
        * { box-sizing: border-box; }
        body { max-width: 760px; margin: 24px auto; padding: 0 24px; color: #17232d; font: 11pt/1.45 "Segoe UI", system-ui, sans-serif; }
        .acciones { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 20px; margin-bottom: 28px; }
        .acciones a { color: #175cba; }
        .acciones button { min-height: 44px; padding: 8px 16px; cursor: pointer; }
        a:focus-visible, button:focus-visible { outline: 2px solid #175cba; outline-offset: 3px; }
        header { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
        header img { width: 56px; height: 60px; object-fit: contain; }
        .institucion { flex: 1 1 14rem; }
        .folio { font-weight: 600; font-variant-numeric: tabular-nums; }
        h1 { margin: 42px 0 18px; text-align: center; font-size: 15pt; text-transform: uppercase; }
        p { margin: 0 0 12px; overflow-wrap: anywhere; }
        dl { margin: 24px 0; }
        dl > div { display: grid; grid-template-columns: 6rem minmax(0, 1fr); gap: 8px; }
        dt { font-weight: 700; }
        dd { margin: 0; overflow-wrap: anywhere; }
        .motivo { white-space: pre-line; }
        .firmas { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 42px 10%; padding-top: 46px; text-align: center; break-inside: avoid; }
        .firma { border-top: 1px solid #17232d; padding-top: 6px; font-size: 10pt; }
        .jefatura { grid-column: 1 / -1; justify-self: center; width: min(100%, 18rem); }
        .copias { margin-top: 22px; font-size: 10pt; break-inside: avoid; }
        @media screen and (max-width: 400px) {
            .firmas { grid-template-columns: 1fr; }
            .jefatura { width: 100%; }
        }
        @page { size: letter portrait; margin: 17mm 21mm; }
        @media print {
            body { max-width: none; margin: 0; padding: 0; color: #000; }
            .acciones { display: none; }
            header, dl > div { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <nav class="acciones" aria-label="Acciones del pase">
        @if ($mensaje = session()->pull('pase_impresion_'.$pase->id))
            <p role="status">{{ $mensaje }}</p>
        @endif
        <a href="{{ route($pase->servicio_id === null ? 'taller.salidas.historial' : 'taller.salidas.index') }}">Volver a pases de salida</a>
        <button type="button" onclick="window.print()">Imprimir / Guardar como PDF</button>
    </nav>

    <header>
        <img src="{{ asset('image/LogoLaCeibaPNG.webp') }}" alt="Escudo de La Ceiba" width="56" height="60">
        <div class="institucion">
            <strong>Departamento de Informática</strong><br>
            Municipalidad de La Ceiba<br>
            informatica@alcaldialaceiba.hn
        </div>
        <div class="folio">Folio {{ $pase->folio() }}</div>
    </header>

    <main>
        <h1>Pase de salida</h1>
        <p>El {{ $pase->fecha_salida->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY') }} se autoriza la salida de los predios del edificio municipal del equipo descrito a continuación, con destino a <strong>{{ $pase->destino }}</strong>.</p>

        <dl aria-label="Descripción del equipo">
            @foreach (\App\Models\PaseSalida::CAMPOS_EQUIPO as $campo => $etiqueta)
                <div><dt>{{ $etiqueta }}:</dt><dd>{{ filled($pase->{$campo}) ? $pase->{$campo} : 'Sin registrar' }}</dd></div>
            @endforeach
        </dl>

        <p><strong>Justificación:</strong> <span class="motivo">{{ $pase->justificacion }}</span></p>
        <p><strong>Técnico asignado:</strong> {{ $pase->tecnico_asignado }}</p>

        <section class="firmas" aria-label="Firmas de autorización">
            <p class="firma"><strong>Gerencia Municipal</strong></p>
            <p class="firma"><strong>Responsable del equipo</strong><br>{{ $pase->responsable }}</p>
            <p class="firma jefatura"><strong>Jefatura de Informática</strong></p>
        </section>
    </main>

    <footer class="copias">
        <p>CC. Archivo<br>CC. Gerencia<br>CC. Vigilancia<br>CC. {{ $pase->destino }}</p>
    </footer>
</body>
</html>
