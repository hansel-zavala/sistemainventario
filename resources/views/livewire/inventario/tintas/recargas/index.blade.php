<div>

    <x-page-header class="mb-6" section="Gestión de inventario" icon="refill"
        title="Recargas de tinta" description="Registro de recargas realizadas a impresoras.">
        <x-slot:actions>
            @if (auth()->user()->can('inventario.recargas.registrar'))
                <button
                    type="button"
                    wire:click="nuevaRecarga"
                    class="primary-button"
                >
                    + Nueva recarga
                </button>
            @endif
        </x-slot:actions>
    </x-page-header>


    {{-- Mensaje --}}
    @if (session()->has('mensaje'))

        <div class="mb-6 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-green-700">
            {{ session('mensaje') }}
        </div>

    @endif


    @php
        /** @var string $filtroEquipo */
        /** @var string $filtroColor */
        /** @var string $filtroUsuario */
        /** @var string $orden */

        $columns = \App\Services\RecargasTable::COLUMNS;
        $orders = \App\Services\MovimientosTable::ORDERS;
        $selects = [
            'filtroEquipo' => ['Impresora', $printerOptions],
            'filtroColor' => ['Color', $colorOptions],
            'filtroUsuario' => ['Técnico', $userOptions],
            'orden' => ['Orden por fecha', $orders],
        ];
        $activeFilters = array_filter([
            'filtroEquipo' => isset($printerOptions[$filtroEquipo]) ? 'Impresora: '.$printerOptions[$filtroEquipo] : null,
            'filtroColor' => $filtroColor !== '' ? 'Color: '.$filtroColor : null,
            'filtroUsuario' => isset($userOptions[$filtroUsuario]) ? 'Técnico: '.$userOptions[$filtroUsuario] : null,
            'orden' => $orden !== \App\Services\MovimientosTable::DEFAULT_ORDER && isset($orders[$orden]) ? 'Orden: '.$orders[$orden] : null,
            'desde' => $desde !== '' ? 'Desde: '.$desde : null,
            'hasta' => $hasta !== '' ? 'Hasta: '.$hasta : null,
        ]);
    @endphp

    <x-data-table id="recargas-tinta" label="Historial de recargas" :columns="$columns"
        :show-columns="false" :sortable="false" :show-actions="false"
        :collapsible-filters="true" :active-filter-count="count($activeFilters)"
        :export-disabled="$filterErrors->isNotEmpty()" search-label="Buscar recargas"
        search-placeholder="Impresora, inventario, tinta, color, observaciones o técnico...">
        <x-slot:filters>
            @foreach ($selects as $field => [$label, $options])
                <x-searchable-select wire:key="recargas-select-{{ $field }}" id="recargas-filter-{{ $field }}"
                    :label="$label" :options="$options" :model="$field" :all-label="$field === 'orden' ? null : 'Todos'"
                    :error-id="$filterErrors->has($field) ? 'recargas-filter-error' : null" />
            @endforeach
            @foreach (['desde' => 'Desde', 'hasta' => 'Hasta'] as $field => $label)
                <label wire:key="recargas-date-{{ $field }}" class="text-sm font-medium text-muted">{{ $label }}
                    <input type="date" wire:model.live="{{ $field }}" @if ($filterErrors->has($field)) aria-invalid="true" aria-describedby="recargas-filter-error" @endif
                        class="mt-1 min-h-11 w-full rounded-lg border border-line bg-surface px-3 text-sm text-ink">
                </label>
            @endforeach
        </x-slot:filters>
        @if (auth()->user()->can('inventario.recargas.exportar'))
            <x-slot:export>
                <x-table-export id="recargas-tinta" :action="route('inventario.tintas.recargas.exportar')" :buscar="$buscar"
                    :visible-columns="array_keys($columns)" :export-filters="$filters" :show-date-fields="false" />
            </x-slot:export>
        @endif
        <x-slot:summary>
            @if ($filterErrors->isNotEmpty())
                <span id="recargas-filter-error" class="text-red-700">{{ $filterErrors->first() }}</span>
            @else
                Mostrando {{ $recargas->count() }} de {{ $recargas->total() }} recargas encontradas
            @endif
        </x-slot:summary>
        <x-slot:filterChips>
            @foreach ($activeFilters as $filter => $label)
                <button type="button" wire:key="recargas-chip-{{ $filter }}" wire:click="removeFilter('{{ $filter }}')"
                    wire:loading.attr="disabled" aria-label="Quitar filtro {{ $label }}"
                    class="inline-flex min-h-8 max-w-full cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-canvas px-2.5 py-1 text-left text-sm text-ink hover:bg-accent-soft disabled:opacity-50">
                    <span class="min-w-0 wrap-break-word">{{ $label }}</span>
                    <x-icon name="close" class="size-3.5" />
                </button>
            @endforeach
        </x-slot:filterChips>
        <x-slot:content>
            <div class="space-y-3 p-3 sm:p-4">
                @forelse ($recargas as $recarga)
                    @include('livewire.inventario.tintas.recargas.tarjeta-historial', ['recarga' => $recarga])
                @empty
                    <p class="rounded-xl border border-line bg-canvas px-4 py-10 text-center text-sm text-muted">
                        {{ $filterErrors->isNotEmpty() ? 'Corrija los filtros para ver las recargas.' : 'No se encontraron recargas de tinta.' }}
                    </p>
                @endforelse
            </div>
        </x-slot:content>
        <x-slot:pagination>
            <x-table-pagination :paginator="$recargas" label="Paginación de recargas de tinta" />
        </x-slot:pagination>
    </x-data-table>

    @if ($mostrarModal)
        @include('livewire.inventario.tintas.recargas.modal')
    @endif
</div>
