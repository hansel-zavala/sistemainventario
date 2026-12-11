<div class="space-y-6">
    <x-page-header section="Gestión de taller" icon="tools"
        :title="$ingreso?->folio ? 'Atención '.$ingreso->folio : ($ingreso ? 'Borrador de atención' : 'Nueva atención')"
        :description="$ingreso ? trim(($ingreso->tipo_equipo ?? '').' '.($ingreso->marca ?? '')) : null">
        <x-slot:actions>
            <a href="{{ route('taller.atencion.index') }}" class="secondary-button">Volver a atenciones</a>
        </x-slot:actions>
    </x-page-header>

    <nav aria-label="Etapas de la atención" class="rounded-xl border border-line bg-surface p-4 shadow-sm sm:p-6">
        <ol class="grid grid-cols-2 gap-4 sm:grid-cols-4 sm:gap-0">
            @foreach ($etapas as $clave => [$nombre, $estado, $completada])
                @php($actual = $etapa === $clave)
                <li class="relative min-w-0 text-center" @if ($actual) aria-current="step" @endif>
                    @unless ($loop->last)
                        <span aria-hidden="true" class="absolute top-5 left-[calc(50%+1.5rem)] hidden h-px w-[calc(100%-3rem)] bg-line sm:block"></span>
                    @endunless
                    <span @class([
                        'mx-auto grid size-10 place-items-center rounded-full border text-sm font-semibold tabular-nums',
                        'border-accent bg-accent text-white ring-2 ring-accent-soft' => $actual,
                        'border-emerald-200 bg-emerald-50 text-emerald-800' => $completada && ! $actual,
                        'border-line bg-canvas text-muted' => ! $completada && ! $actual,
                    ])>
                        @if ($completada && ! $actual)
                            <x-icon name="check" class="size-4" />
                        @else
                            {{ $loop->iteration }}
                        @endif
                    </span>
                    @if (! $actual && $puedeContinuar && in_array($clave, ['ingreso', 'servicio'], true))
                        <a href="{{ route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => $clave]) }}"
                            class="mt-2 inline-flex min-h-7 items-center rounded text-sm font-semibold text-accent-ink underline-offset-4 hover:underline">{{ $nombre }}</a>
                    @else
                        <span class="mt-2 flex min-h-7 items-center justify-center text-sm font-semibold">{{ $nombre }}</span>
                    @endif
                    <span class="block text-xs text-muted">{{ $estado }}</span>
                </li>
            @endforeach
        </ol>
    </nav>

    @if ($etapa === 'ingreso')
        @if ($ingreso?->emitido())
            @if ($puedeContinuar)
                <div class="flex justify-end">
                    <a href="{{ route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'servicio']) }}" class="primary-button">
                        Continuar a Servicio <x-icon name="arrow-right" class="size-4" />
                    </a>
                </div>
            @else
                <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    Adjunta la hoja de ingreso firmada para continuar a Servicio.
                </p>
            @endif
        @endif
        <livewire:taller.ingresos.formulario :ingreso="$ingreso" :en-atencion="true" :key="'atencion-ingreso-'.($ingresoId ?? 'nuevo')" />
    @else
        <section aria-labelledby="servicio-atencion" class="space-y-3 rounded-xl border border-line bg-surface p-4 sm:p-6">
            <h2 id="servicio-atencion" class="text-lg font-semibold">Servicio</h2>
            @if ($servicio)
                <p class="text-sm text-muted">Hoja de servicio {{ $servicio->folio() }}.</p>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('taller.servicio.imprimir', $servicio) }}" class="secondary-button rounded-full">
                        <x-icon name="printer" class="size-4" /> Imprimir hoja de servicio
                    </a>
                    @if ($diagnostico)
                        <a href="{{ route('taller.diagnostico.imprimir', $servicio) }}" class="secondary-button rounded-full">Ver diagnóstico</a>
                    @endif
                    @if ($pase)
                        <a href="{{ route('taller.salidas.imprimir', $pase) }}" class="secondary-button rounded-full">Ver pase de salida</a>
                    @endif
                </div>
            @else
                <p class="text-sm text-muted">La hoja de servicio está pendiente de registrar.</p>
            @endif
        </section>
    @endif
</div>
