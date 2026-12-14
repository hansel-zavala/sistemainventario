<div>

    <x-page-header class="mb-6" section="Movimientos de inventario" icon="box-in"
        title="Entradas de inventario" description="Registro de artículos que ingresan al inventario.">
        <x-slot:actions>
            @if (auth()->user()->can('movimientos.entradas.registrar'))
                <button
                    type="button"
                    wire:click="nuevaEntrada"
                    class="primary-button"
                >
                    + Nueva entrada
                </button>
            @endif
        </x-slot:actions>
    </x-page-header>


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
        $columns = \App\Services\EntradasTable::COLUMNS;
        $orders = \App\Services\MovimientosTable::ORDERS;

        $activeFilters = array_filter([
            'orden' => $orden !== \App\Services\MovimientosTable::DEFAULT_ORDER && isset($orders[$orden]) ? 'Orden: '.$orders[$orden] : null,
            'tipoArticulo' => isset($types[$tipoArticulo]) ? 'Tipo de artículo: '.$types[$tipoArticulo] : null,
            'desde' => $desde !== '' ? 'Desde: '.$desde : null,
            'hasta' => $hasta !== '' ? 'Hasta: '.$hasta : null,
        ]);
    @endphp

    <x-data-table id="entradas" label="Listado de entradas" :columns="$columns"
        :show-columns="false" :sortable="false" :show-actions="false"
        :collapsible-filters="true" :active-filter-count="count($activeFilters)"
        :export-disabled="$filterErrors->isNotEmpty()" search-label="Buscar entradas"
        search-placeholder="Artículo, código, color, observaciones o usuario...">
        <x-slot:filters>
            <x-searchable-select id="entradas-filter-tipoArticulo" label="Tipo de artículo"
                :options="$types" model="tipoArticulo" all-label="Todos" class="sm:col-span-2"
                :error-id="$filterErrors->has('tipoArticulo') ? 'entradas-filter-error' : null" />
            <x-searchable-select id="entradas-filter-orden" label="Orden por fecha"
                :options="$orders" model="orden" class="sm:col-span-2"
                :error-id="$filterErrors->has('orden') ? 'entradas-filter-error' : null" />
            @foreach (['desde' => 'Desde', 'hasta' => 'Hasta'] as $field => $label)
                <label wire:key="entradas-filter-{{ $field }}" class="text-sm font-medium text-muted">{{ $label }}
                    <input type="date" wire:model.live="{{ $field }}" @if ($filterErrors->has($field)) aria-invalid="true" aria-describedby="entradas-filter-error" @endif
                        class="mt-1 min-h-11 w-full rounded-lg border border-line bg-surface px-3 text-sm text-ink">
                </label>
            @endforeach
        </x-slot:filters>
        @if (auth()->user()->can('movimientos.entradas.exportar'))
            <x-slot:export>
                <x-table-export id="entradas" :action="route('movimientos.entradas.exportar')" :buscar="$buscar"
                    :visible-columns="array_keys($columns)" :export-filters="$filters" :show-date-fields="false" />
            </x-slot:export>
        @endif
        <x-slot:summary>
            @if ($filterErrors->isNotEmpty())
                <span id="entradas-filter-error" class="text-red-700">{{ $filterErrors->first() }}</span>
            @else
                Mostrando {{ $movimientos->count() }} de {{ $movimientos->total() }} entradas encontradas
            @endif
        </x-slot:summary>
        <x-slot:filterChips>
            @foreach ($activeFilters as $filter => $label)
                <button type="button" wire:key="entradas-filter-chip-{{ $filter }}" wire:click="removeFilter('{{ $filter }}')"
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
                    @include('livewire.movimientos.entradas.tarjeta-historial', ['movimiento' => $movimiento])
                @empty
                    <p class="rounded-xl border border-line bg-canvas px-4 py-10 text-center text-sm text-muted">
                        {{ $filterErrors->isNotEmpty() ? 'Corrija los filtros para ver las entradas.' : 'No se encontraron entradas.' }}
                    </p>
                @endforelse
            </div>
        </x-slot:content>
        <x-slot:pagination>
            <x-table-pagination :paginator="$movimientos" label="Paginación de entradas" />
        </x-slot:pagination>
    </x-data-table>


    @if ($mostrarModal)
        @include('livewire.movimientos.entradas.modal')
    @endif
</div>
