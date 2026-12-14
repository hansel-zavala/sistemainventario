<div>

    <x-page-header class="mb-6" section="Movimientos de inventario" icon="box-out"
        title="Salidas de inventario" description="Registro de artículos que salen del inventario.">
        <x-slot:actions>
            @if (auth()->user()->can('movimientos.salidas.registrar'))
                <button
                    type="button"
                    wire:click="nuevaSalida"
                    class="primary-button"
                >
                    + Nueva salida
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
        /** @var string $orden */
        /** @var string $tipoArticulo */
        /** @var string $destino */

        $types = \App\Services\MovimientosTable::TYPES;
        $columns = \App\Services\SalidasTable::COLUMNS;
        $orders = \App\Services\MovimientosTable::ORDERS;

        $activeFilters = array_filter([
            'orden' => $orden !== \App\Services\MovimientosTable::DEFAULT_ORDER && isset($orders[$orden]) ? 'Orden: '.$orders[$orden] : null,
            'tipoArticulo' => isset($types[$tipoArticulo]) ? 'Tipo de artículo: '.$types[$tipoArticulo] : null,
            'desde' => $desde !== '' ? 'Desde: '.$desde : null,
            'hasta' => $hasta !== '' ? 'Hasta: '.$hasta : null,
            'destino' => isset($destinationOptions[$destino]) ? 'Departamento destino: '.$destinationOptions[$destino] : null,
        ]);
    @endphp

    <x-data-table id="salidas" label="Listado de salidas" :columns="$columns"
        :show-columns="false" :sortable="false" :show-actions="false"
        :collapsible-filters="true" :active-filter-count="count($activeFilters)"
        :export-disabled="$filterErrors->isNotEmpty()" search-label="Buscar salidas"
        search-placeholder="Artículo, código, color, observaciones o usuario...">
        <x-slot:filters>
            <x-searchable-select id="salidas-filter-tipoArticulo" label="Tipo de artículo"
                :options="$types" model="tipoArticulo" all-label="Todos" class="sm:col-span-2"
                :error-id="$filterErrors->has('tipoArticulo') ? 'salidas-filter-error' : null" />
            <x-searchable-select id="salidas-filter-destino" label="Departamento destino"
                :options="$destinationOptions" model="destino" all-label="Todos" class="sm:col-span-2"
                :error-id="$filterErrors->has('destino') ? 'salidas-filter-error' : null" />
            <x-searchable-select id="salidas-filter-orden" label="Orden por fecha"
                :options="$orders" model="orden" class="sm:col-span-2"
                :error-id="$filterErrors->has('orden') ? 'salidas-filter-error' : null" />
            @foreach (['desde' => 'Desde', 'hasta' => 'Hasta'] as $field => $label)
                <label wire:key="salidas-filter-{{ $field }}" class="text-sm font-medium text-muted">{{ $label }}
                    <input type="date" wire:model.live="{{ $field }}" @if ($filterErrors->has($field)) aria-invalid="true" aria-describedby="salidas-filter-error" @endif
                        class="mt-1 min-h-11 w-full rounded-lg border border-line bg-surface px-3 text-sm text-ink">
                </label>
            @endforeach
        </x-slot:filters>
        @if (auth()->user()->can('movimientos.salidas.exportar'))
            <x-slot:export>
                <x-table-export id="salidas" :action="route('movimientos.salidas.exportar')" :buscar="$buscar"
                    :visible-columns="array_keys($columns)" :export-filters="$filters" :show-date-fields="false" />
            </x-slot:export>
        @endif
        <x-slot:summary>
            @if ($filterErrors->isNotEmpty())
                <span id="salidas-filter-error" class="text-red-700">{{ $filterErrors->first() }}</span>
            @else
                Mostrando {{ $movimientos->count() }} de {{ $movimientos->total() }} salidas encontradas
            @endif
        </x-slot:summary>
        <x-slot:filterChips>
            @foreach ($activeFilters as $filter => $label)
                <button type="button" wire:key="salidas-filter-chip-{{ $filter }}" wire:click="removeFilter('{{ $filter }}')"
                    wire:loading.attr="disabled" aria-label="Quitar filtro {{ $label }}"
                    class="inline-flex min-h-8 max-w-full cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-canvas px-2.5 py-1 text-left text-sm text-ink hover:bg-accent-soft disabled:opacity-50">
                    <span class="min-w-0 wrap-break-word">{{ $label }}</span>
                    <x-icon name="close" class="size-3.5" />
                </button>
            @endforeach
        </x-slot:filterChips>
        <x-slot:content>
            <div class="space-y-3 p-3 sm:p-4">
                @forelse ($movimientos as $movimiento)
                    @include('livewire.movimientos.salidas.tarjeta-historial', ['movimiento' => $movimiento])
                @empty
                    <p class="rounded-xl border border-line bg-canvas px-4 py-10 text-center text-sm text-muted">
                        {{ $filterErrors->isNotEmpty() ? 'Corrija los filtros para ver las salidas.' : 'No se encontraron salidas.' }}
                    </p>
                @endforelse
            </div>
        </x-slot:content>
        <x-slot:pagination>
            <x-table-pagination :paginator="$movimientos" label="Paginación de salidas" />
        </x-slot:pagination>
    </x-data-table>

    @if ($mostrarModal)
        @include('livewire.movimientos.salidas.modal')
    @endif

</div>
