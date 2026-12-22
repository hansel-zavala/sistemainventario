<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hoja de servicio {{ $servicio->folio() }} | Municipalidad de La Ceiba</title>
    <style>
        * { box-sizing: border-box; }
        body { color: #17232d; background: #f4f6f9; font: 10pt/1.35 "Segoe UI", system-ui, sans-serif; margin: 0; padding: 16px; }
        main, .acciones { max-width: 190mm; margin: 0 auto; }
        .acciones { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-bottom: 16px; }
        .acciones a { color: #175cba; }
        .acciones button { cursor: pointer; padding: 8px 14px; }
        .copia { background: white; margin-bottom: 16px; padding: 18px 24px; border: 1px solid #cad2d9; }
        header { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; border-bottom: 1px solid #17232d; padding-bottom: 8px; }
        .destino { margin: 0 0 0 auto; font-size: 9pt; text-align: right; }
        h1 { margin: 10px 0; font-size: 16pt; }
        h1 strong { color: #8a2527; font-variant-numeric: tabular-nums; }
        dl { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px 14px; margin: 0; }
        dl > div { border-bottom: 1px solid #9aa8b2; padding-bottom: 3px; }
        dt, .firma span { color: #3b4a56; font-size: 9pt; }
        dd { margin: 1px 0 0; min-height: 1.1em; overflow-wrap: anywhere; }
        h2 { font-size: 10pt; margin: 8px 0 4px; break-after: avoid; }
        .texto { min-height: 2.4em; border: 1px solid #9aa8b2; margin: 0; padding: 4px 6px; white-space: pre-wrap; overflow-wrap: anywhere; }
        .firmas { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-top: 10px; break-inside: avoid; }
        .firma { padding-top: 22px; overflow-wrap: anywhere; }
        .firma strong, .firma span { display: block; }
        .firma strong { border-top: 1px solid #17232d; padding-top: 3px; }
        @media screen and (max-width: 480px) { dl, .firmas { grid-template-columns: 1fr; } .copia { padding: 12px; } }
        @media print {
            body { background: white; padding: 0; }
            main { max-width: none; }
            .acciones { display: none; }
            .copia { border: 0; margin: 0; padding: 0; }
            .copia + .copia { break-before: page; }
            header, dl > div { break-inside: avoid; }
        }
    </style>
    <x-estilos-impresion :diseno="$diseno" />
</head>
<body>
    <div class="acciones">
        @if (auth()->user()->can('taller.servicio.ver'))
            <a href="{{ route('taller.servicio.index') }}">Volver a Servicio</a>
        @endif
        <button type="button" onclick="window.print()">Imprimir las dos copias</button>
    </div>

    <main>
        @foreach (['Copia de Informática', 'Copia del departamento de origen'] as $destino)
            <article class="copia" aria-labelledby="hoja-servicio-{{ $loop->iteration }}">
                <header>
                    <x-encabezado-institucional :encabezado="$encabezado" :estilo="$diseno['encabezado']" />
                    <p class="destino">{{ $destino }}</p>
                </header>

                <h1 id="hoja-servicio-{{ $loop->iteration }}">{{ $diseno['titulo'] }} N.º <strong>{{ $servicio->folio() }}</strong></h1>
                <dl>
                    @foreach ([
                        'Departamento' => $servicio->departamento,
                        'Nombre del usuario' => $servicio->usuario,
                        'Fecha de entrega' => $servicio->entrega_en->format('d/m/Y'),
                        'Hora de entrega' => $servicio->entrega_en->format('H:i'),
                        'Tipo de aparato' => $servicio->tipo_aparato,
                        'Marca' => $servicio->marca,
                        'Modelo' => $servicio->modelo,
                        'Número de inventario' => $servicio->numero_inventario,
                        'Número de serie' => $servicio->numero_serie,
                    ] as $etiqueta => $valor)
                        <div><dt>{{ $etiqueta }}</dt><dd>{{ $valor }}</dd></div>
                    @endforeach
                </dl>

                @foreach ([
                    'Descripción del equipo' => $servicio->descripcion_equipo,
                    'Falla reportada por el usuario' => $servicio->falla_reportada,
                    'Accesorios o periféricos entregados' => $servicio->accesorios,
                    'Trabajo realizado por Informática' => $servicio->trabajo_realizado,
                ] as $etiqueta => $valor)
                    <h2>{{ $etiqueta }}</h2>
                    <p class="texto">{{ $valor }}</p>
                @endforeach

                <h2>Recepción</h2>
                <dl><div><dt>Fecha y hora de recepción</dt><dd>{{ $servicio->recepcion_en?->format('d/m/Y H:i') }}</dd></div></dl>
                <div class="firmas">
                    <div class="firma"><strong>{{ $servicio->tecnico_asignado }}</strong><span>Firma del técnico asignado</span></div>
                    <div class="firma"><strong>{{ $servicio->recibido_por ?: 'Recibido por' }}</strong><span>Firma y sello de quien recibe</span></div>
                    <div class="firma">
                        <strong>{{ $nombreJefe !== '' ? $nombreJefe : ($cargoFirmante ?? 'Jefatura de Informática') }}</strong>
                        @if ($nombreJefe !== '' || $cargoFirmante === null)
                            <span>{{ $cargoFirmante ?? 'Firma del jefe de Informática' }}</span>
                        @endif
                    </div>
                </div>
                <x-cierre-impresion :diseno="$diseno" />
            </article>
        @endforeach
    </main>
</body>
</html>
