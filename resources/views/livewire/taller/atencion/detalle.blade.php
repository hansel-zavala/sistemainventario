<div class="space-y-6">
    <x-page-header section="Gestión de taller" icon="tools"
        :title="$ingreso?->folio ? 'Atención '.$ingreso->folio : ($ingreso ? 'Borrador de atención' : 'Nueva atención')"
        :description="$ingreso ? trim(($ingreso->tipo_equipo ?? '').' '.($ingreso->marca ?? '')) : null">
        <x-slot:actions>
            @if (auth()->user()->can('taller.ingresos.ver'))
                <a href="{{ route('taller.atencion.index') }}" class="secondary-button">Volver a atenciones</a>
            @endif
        </x-slot:actions>
    </x-page-header>

    <nav aria-label="Etapas de la atención" class="rounded-xl border border-line bg-surface p-4 shadow-sm sm:p-6">
        <ol class="grid grid-cols-2 gap-4 sm:grid-cols-5 sm:gap-0">
            @foreach ($etapas as $clave => [$nombre, $estado, $completada, $disponible])
                @php($actual = $etapaActual === $clave)
                <li class="relative min-w-0 text-center last:col-span-2 sm:last:col-span-1" @if ($actual) aria-current="step" @endif>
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
                    @if (! $actual && $disponible)
                        @if (auth()->user()->can('taller.ingresos.detalle'))
                            <a href="{{ route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => $clave]) }}"
                                class="mt-2 inline-flex min-h-7 items-center rounded text-sm font-semibold text-accent-ink underline-offset-4 hover:underline">{{ $nombre }}</a>
                        @endif
                    @else
                        <span class="mt-2 flex min-h-7 items-center justify-center text-sm font-semibold">{{ $nombre }}</span>
                    @endif
                    <span class="block text-xs text-muted">{{ $estado }}</span>
                </li>
            @endforeach
        </ol>
    </nav>

    @if (session('atencion_mensaje'))
        <p role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('atencion_mensaje') }}
        </p>
    @endif

    @if ($etapaActual === 'ingreso')
        @if ($ingreso?->emitido() && ! $puedeContinuar)
            <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                Adjunta la hoja de ingreso firmada para continuar a Servicio.
            </p>
        @endif
        <livewire:taller.ingresos.formulario :ingreso="$ingreso" :en-atencion="true" :key="'atencion-ingreso-'.($ingresoId ?? 'nuevo')" />
    @elseif ($etapaActual === 'servicio' && $servicio === null)
        <livewire:taller.servicio.index :ingreso-atencion="$ingreso" :key="'atencion-servicio-'.$ingresoId" />
    @elseif ($etapaActual === 'servicio')
        <section aria-labelledby="servicio-atencion" class="space-y-3 rounded-xl border border-line bg-surface p-4 sm:p-6">
            <h2 id="servicio-atencion" class="text-lg font-semibold">Servicio</h2>
            <p class="text-sm text-muted">Hoja de servicio {{ $servicio->folio() }}.</p>
            @if (auth()->user()->can('taller.servicio.imprimir'))
                <a href="{{ route('taller.servicio.imprimir', $servicio) }}" class="secondary-button rounded-full">
                    <x-icon name="printer" class="size-4" /> Imprimir hoja de servicio
                </a>
            @endif
        </section>

        @if ($puedeCambiarDecision)
            <section aria-labelledby="decision-diagnostico" class="space-y-3 rounded-xl border border-line bg-surface p-4 sm:p-6">
                <h2 id="decision-diagnostico" class="text-lg font-semibold">¿Se realizará un diagnóstico a este equipo?</h2>
                @if ($diagnosticoRequerido !== null)
                    <p class="text-sm text-muted">Respuesta registrada: {{ $diagnosticoRequerido ? 'Sí' : 'No' }}.</p>
                @endif
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="decidirDiagnostico('si')" wire:loading.attr="disabled" wire:target="decidirDiagnostico" class="primary-button">Sí</button>
                    <button type="button" wire:click="decidirDiagnostico('no')" wire:loading.attr="disabled" wire:target="decidirDiagnostico" class="secondary-button">No</button>
                </div>
            </section>
        @endif
    @elseif ($etapaActual === 'diagnostico' && $diagnostico === null)
        <div class="flex justify-end">
            @if (auth()->user()->can('taller.ingresos.detalle') && auth()->user()->can('taller.servicio.decidir-diagnostico'))
                <a href="{{ route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'servicio']) }}" class="secondary-button">Cambiar decisión</a>
            @endif
        </div>
        <livewire:taller.diagnostico.index :servicio-atencion="$servicio" :key="'atencion-diagnostico-'.$servicio->id" />
    @elseif ($etapaActual === 'diagnostico')
        <section aria-labelledby="diagnostico-atencion" class="space-y-3 rounded-xl border border-line bg-surface p-4 sm:p-6">
            <h2 id="diagnostico-atencion" class="text-lg font-semibold">Diagnóstico</h2>
            <div class="flex flex-wrap gap-2">
                @if (auth()->user()->can('taller.diagnostico.imprimir'))
                    <a href="{{ route('taller.diagnostico.imprimir', $servicio) }}" class="secondary-button rounded-full">Ver diagnóstico</a>
                @endif
                @if (auth()->user()->can('taller.ingresos.detalle') && isset($etapas['pase']))
                    <a href="{{ route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'pase']) }}" class="primary-button">
                        Continuar a Pase de salida <x-icon name="arrow-right" class="size-4" />
                    </a>
                @endif
            </div>
        </section>
    @elseif ($etapaActual === 'documentos')
        @include('livewire.taller.atencion.documentos')
    @elseif ($pase === null)
        @if ($puedeCambiarDecision)
            <div class="flex justify-end">
                @if (auth()->user()->can('taller.ingresos.detalle') && auth()->user()->can('taller.servicio.decidir-diagnostico'))
                    <a href="{{ route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'servicio']) }}" class="secondary-button">Cambiar decisión</a>
                @endif
            </div>
        @endif
        <livewire:taller.salidas.index :servicio-atencion="$servicio" :key="'atencion-pase-'.$servicio->id" />
    @else
        <section aria-labelledby="pase-atencion" class="space-y-3 rounded-xl border border-line bg-surface p-4 sm:p-6">
            <h2 id="pase-atencion" class="text-lg font-semibold">Pase de salida {{ $pase->folio() }}</h2>
            <p class="flex items-center gap-2 text-sm font-medium text-emerald-800">
                <x-icon name="check" class="size-4" /> Atención completada.
            </p>
            <div class="flex flex-wrap gap-2">
                @if (auth()->user()->can('taller.ingresos.detalle'))
                    <a href="{{ route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'documentos']) }}" class="primary-button">
                        Ver documentos <x-icon name="arrow-right" class="size-4" />
                    </a>
                @endif
                @if (auth()->user()->can('taller.pases.imprimir'))
                    <a href="{{ route('taller.salidas.imprimir', $pase) }}" target="_blank" rel="noopener" class="secondary-button rounded-full">
                        <x-icon name="printer" class="size-4" /> Imprimir pase de salida
                    </a>
                @endif
                @if (auth()->user()->can('taller.servicio.imprimir'))
                    <a href="{{ route('taller.servicio.imprimir', $servicio) }}" class="secondary-button rounded-full">Imprimir hoja de servicio</a>
                @endif
            </div>
        </section>
    @endif
</div>
