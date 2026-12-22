<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Diagnóstico técnico · Hoja {{ $servicio->folio() }} | Municipalidad de La Ceiba</title>
    <style>
        * { box-sizing: border-box; }
        body { color: #17232d; background: #f4f6f9; font: 11pt/1.45 "Segoe UI", system-ui, sans-serif; margin: 0; padding: 16px; }
        main, .acciones { max-width: 190mm; margin: 0 auto; }
        .acciones { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-bottom: 16px; }
        .acciones a { color: #175cba; }
        .acciones button { cursor: pointer; padding: 8px 14px; }
        main { background: white; border: 1px solid #cad2d9; padding: clamp(16px, 5vw, 48px); }
        header { display: flex; align-items: center; gap: 10px; font-size: 10pt; }
        h1 { margin: 36px 0; text-align: center; text-transform: uppercase; font-size: 15pt; }
        p { margin: 0 0 20px; overflow-wrap: anywhere; }
        .texto { white-space: pre-wrap; }
        .firma { max-width: 85mm; margin: 75px auto 0; padding-top: 5px; border-top: 1px solid #17232d; text-align: center; break-inside: avoid; overflow-wrap: anywhere; }
        @media print {
            body { background: white; padding: 0; }
            .acciones { display: none; }
            main { max-width: none; margin: 0; padding: 0; border: 0; }
            header { break-inside: avoid; }
            h1 { break-after: avoid; }
        }
    </style>
    <x-estilos-impresion :diseno="$diseno" />
</head>
<body>
    <nav class="acciones" aria-label="Acciones del diagnóstico">
        @if (auth()->user()->can('taller.diagnostico.ver'))
            <a href="{{ route('taller.diagnostico.index') }}">Volver a Diagnóstico</a>
        @endif
        <button type="button" onclick="window.print()">Imprimir diagnóstico</button>
    </nav>

    <main>
        <header>
            <x-encabezado-institucional :encabezado="$encabezado" :estilo="$diseno['encabezado']" />
        </header>

        <h1>{{ $diseno['titulo'] }}</h1>
        <p><strong>{{ $diseno['titulo'] }} N.º {{ $servicio->folio() }}</strong></p>
        <p>El {{ $diagnostico->fecha->locale('es')->isoFormat('dddd D [de] MMMM [del año] YYYY') }} se realizó, en las oficinas del Departamento de Informática, la revisión de un equipo asignado al departamento de {{ $diagnostico->departamento }}.</p>

        <p><strong>Descripción del equipo:</strong>
            @foreach ($diagnostico->datosEquipo() as $etiqueta => $valor)
                {{ $etiqueta }}: {{ filled($valor) ? $valor : 'Sin registrar' }}{{ $loop->last ? '.' : ',' }}
            @endforeach
            @if (filled($diagnostico->descripcion_equipo))
                <br><span class="texto">{{ $diagnostico->descripcion_equipo }}</span>
            @endif
        </p>

        <p><strong>Descripción del fallo:</strong> <span class="texto">{{ $diagnostico->descripcion_fallo }}</span></p>
        <p>El técnico asignado por el Departamento de Informática para esta revisión fue <strong>{{ $diagnostico->tecnico_asignado }}</strong>.</p>

        <div class="firma">
            @if ($nombreJefe !== '')
                <strong>{{ $nombreJefe }}</strong><br>
            @endif
            {{ $cargoFirmante ?? 'Jefatura del Departamento de Informática' }}
        </div>
    </main>
    <x-cierre-impresion :diseno="$diseno" />
</body>
</html>
