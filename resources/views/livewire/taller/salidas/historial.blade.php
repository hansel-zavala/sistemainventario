<div>
    <x-page-header class="mb-6" section="Gestión de taller" icon="history"
        title="Pases anteriores" description="Consulta y vuelve a imprimir los pases de salida emitidos.">
        <x-slot:actions>
            @if (auth()->user()->can('taller.pases.ver'))
                <a href="{{ route('taller.salidas.index') }}" class="secondary-button">Volver a equipos con hoja de servicio</a>
            @endif
        </x-slot:actions>
    </x-page-header>

    <section aria-labelledby="historial-pases" class="rounded-xl border border-line bg-surface shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line p-4">
            <h2 id="historial-pases" class="text-sm font-semibold text-ink">Historial de pases</h2>
            <label class="flex min-h-11 w-full items-center gap-2 rounded-full border border-line bg-canvas px-3 sm:max-w-sm">
                <x-icon name="search" class="size-4 shrink-0 text-muted" />
                <span class="sr-only">Buscar pases de salida</span>
                <input type="search" wire:model.live.debounce.300ms="buscar" maxlength="100" placeholder="Folio, inventario, serie o destino"
                    class="min-w-0 grow rounded-full bg-transparent px-1 py-2 text-sm text-ink placeholder:text-muted">
            </label>
        </div>

        @if ($pases->isEmpty())
            <p class="px-4 py-12 text-center text-sm text-muted">
                {{ filled($buscar) ? 'No se encontraron pases con esa búsqueda.' : 'No hay pases anteriores.' }}
            </p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($pases as $pase)
                    <li wire:key="pase-{{ $pase->id }}" class="flex flex-wrap items-center justify-between gap-x-5 gap-y-2 px-4 py-4">
                        <div class="min-w-0 wrap-anywhere">
                            <p class="text-sm font-semibold text-ink">{{ $pase->folio() }} <span class="font-normal text-muted">· {{ $pase->fecha_salida->format('d/m/Y') }}</span></p>
                            <p class="mt-1 text-sm text-ink">{{ $pase->tipo_equipo ?: 'Equipo' }} {{ $pase->marca }} {{ $pase->modelo }}</p>
                            <p class="mt-0.5 text-xs text-muted">
                                @if (filled($pase->numero_inventario)) Inventario {{ $pase->numero_inventario }} · @endif
                                Destino: {{ $pase->destino }}
                            </p>
                        </div>
                        @include('livewire.taller.salidas.acciones-pase', ['pase' => $pase])
                    </li>
                @endforeach
            </ul>
            @if ($pases->hasPages())
                <div class="border-t border-line p-4">
                    <x-tablas.table-pagination :paginator="$pases" label="Paginación de pases de salida" />
                </div>
            @endif
        @endif
    </section>

    @if ($paseEditando !== null)
        @include('livewire.taller.salidas.modal')
    @endif
</div>
