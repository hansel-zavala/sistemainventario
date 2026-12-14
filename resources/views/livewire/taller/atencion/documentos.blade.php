@php
    $documentos = [
        ['Hoja de ingreso', 'Imprimir hoja de ingreso', (auth()->user()->can('taller.ingresos.imprimir') ? route('taller.ingresos.imprimir', $ingreso) : null)],
        ['Hoja de servicio', 'Imprimir hoja de servicio', (auth()->user()->can('taller.servicio.imprimir') ? route('taller.servicio.imprimir', $servicio) : null)],
        ['Diagnóstico', 'Imprimir diagnóstico', $diagnostico ? (auth()->user()->can('taller.diagnostico.imprimir') ? route('taller.diagnostico.imprimir', $servicio) : null) : null],
        ['Pase de salida', 'Imprimir pase de salida', (auth()->user()->can('taller.pases.imprimir') ? route('taller.salidas.imprimir', $pase) : null)],
    ];
@endphp

<section aria-labelledby="documentos-atencion" class="rounded-xl border border-line bg-surface">
    <header class="flex flex-wrap items-center justify-between gap-2 border-b border-line p-4 sm:px-6">
        <h2 id="documentos-atencion" class="text-lg font-semibold">Documentos de la atención</h2>
        <p class="flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1 text-sm font-medium text-emerald-800">
            <x-icon name="check" class="size-4" /> Atención completada.
        </p>
    </header>

    <ul class="divide-y divide-line">
        @foreach ($documentos as [$nombre, $accion, $url])
            <li class="flex flex-wrap items-center justify-between gap-3 p-4 sm:px-6">
                <h3 class="text-sm font-semibold">{{ $nombre }}</h3>
                @if ($url !== null)
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ $url }}" target="_blank" rel="noopener" class="secondary-button rounded-full">
                            <x-icon name="printer" class="size-4" /> {{ $accion }}
                        </a>
                        @if ($loop->first && filled($ingreso->archivo_firmado))
                            @if (auth()->user()->can('taller.ingresos.descargar-firmado'))
                                <a href="{{ route('taller.ingresos.firmado', $ingreso) }}" class="secondary-button rounded-full">
                                    <x-icon name="download" class="size-4" /> Descargar copia firmada
                                </a>
                            @endif
                        @endif
                    </div>
                @else
                    <span class="rounded-full bg-canvas px-3 py-1 text-xs font-medium text-muted">{{ $estadoDiagnostico }}</span>
                @endif
            </li>
        @endforeach
    </ul>
</section>
