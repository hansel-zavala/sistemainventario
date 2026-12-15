<section aria-labelledby="actividad-reciente" class="col-span-full min-w-0 rounded-xl border border-line bg-surface p-5 shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="flex flex-wrap items-center gap-3">
                <h2 id="actividad-reciente" class="text-lg font-semibold text-ink">{{ $titulo }}</h2>
                <span wire:loading.delay role="status" class="text-sm text-muted">Actualizando…</span>
            </div>
            <p class="text-sm text-muted">Últimas operaciones registradas en el sistema.</p>
        </div>
        @if (count($filtros) > 1)
            <select wire:model.live="filtro" aria-label="Filtrar actividad reciente" class="min-h-11 max-w-full rounded-full border border-line bg-surface px-4 text-sm text-ink">
                @foreach ($filtros as $valor => $nombre)
                    <option value="{{ $valor }}">{{ $nombre }}</option>
                @endforeach
            </select>
        @endif
    </div>
    <div class="mt-3">
        @if ($eventos === null)
            <p class="py-5 text-sm text-muted">Información no disponible <button class="secondary-button" wire:click="$refresh">Reintentar</button></p>
        @elseif (! $eventos)
            <p class="py-6 text-center text-sm text-muted"><strong class="block text-ink">No hay actividad reciente</strong>No se encontraron operaciones para esta selección.</p>
        @else
            <ol class="divide-y divide-line">
                @foreach ($eventos as $evento)
                    @php
                        $fecha = \Illuminate\Support\Carbon::parse($evento->fecha);
                        [$icono, $tono] = match ($evento->tipo) {
                            'entrada', 'apertura' => ['box-in', 'bg-green-100 text-green-800'],
                            'salida' => ['box-out', 'bg-red-100 text-red-800'],
                            'prestamo' => ['loan', 'bg-purple-100 text-purple-800'],
                            'devolucion' => ['return', 'bg-teal-100 text-teal-800'],
                            'recarga' => ['refill', 'bg-indigo-100 text-indigo-800'],
                            default => ['tools', 'bg-accent-soft text-accent-ink'],
                        };
                    @endphp
                    <li wire:key="evento-{{ $evento->fuente }}-{{ $evento->origen_id }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 py-3 text-sm">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl {{ $tono }}"><x-icon :name="$icono" /></span>
                        <div class="min-w-0 grow basis-44 wrap-anywhere">
                            <p class="font-semibold text-ink">{{ $tipos[$evento->tipo] }} #{{ $evento->referencia_id }}</p>
                            <p class="text-muted">{{ $evento->lineas > 1 ? $evento->lineas.' artículos' : $evento->articulo }} · {{ $evento->responsable ?? 'Sistema' }}</p>
                        </div>
                        <time class="ml-auto text-muted tabular-nums" datetime="{{ $fecha->toIso8601String() }}">{{ $fecha->isToday() ? 'Hoy' : $fecha->format('d/m/Y') }}, {{ $fecha->format('H:i') }}</time>
                        @if ($historial && auth()->user()->can('historial.movimientos.detalle'))
                            <a href="{{ route('historial.movimientos', ['fuente' => $evento->fuente, 'evento' => $evento->origen_id]) }}" class="inline-flex min-h-11 items-center font-semibold text-accent-ink hover:underline">
                                {{ $evento->lineas > 1 ? 'Ver último artículo' : 'Ver detalle' }}
                                <span class="sr-only">{{ $tipos[$evento->tipo] }} #{{ $evento->referencia_id }}</span>
                            </a>
                        @elseif ($evento->fuente === 'auditoria_ingreso' && auth()->user()->can('taller.ingresos.detalle'))
                            <a class="inline-flex min-h-11 items-center font-semibold text-accent-ink hover:underline" href="{{ route('taller.atencion.ver', ['ingreso' => $evento->referencia_id, 'etapa' => 'ingreso']) }}">Ver ingreso</a>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3 text-sm font-semibold text-accent-ink">
        @if ($ampliado || $hayMas)
            <button type="button" wire:click="$toggle('ampliado')" class="min-h-11 cursor-pointer hover:underline">{{ $ampliado ? 'Mostrar menos' : 'Mostrar hasta '.$maximo }}</button>
        @endif
        @if ($historial)
            <a href="{{ route('historial.movimientos') }}" class="ml-auto inline-flex min-h-11 items-center gap-2 hover:underline">Ver historial completo <x-icon name="arrow-right" class="size-4" /></a>
        @endif
    </div>
</section>
