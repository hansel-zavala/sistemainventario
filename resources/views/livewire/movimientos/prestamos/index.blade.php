<div>
    <x-page-header class="mb-6" section="Movimientos de inventario" icon="loan"
        title="Préstamos de activos" description="Préstamos de herramientas individuales, herramientas por cantidad y equipos tecnológicos.">
        <x-slot:actions>
            @if (auth()->user()->can('movimientos.prestamos.registrar'))
                <button
                    type="button"
                    wire:click="nuevoPrestamo"
                    class="primary-button"
                >
                    + Nuevo préstamo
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
        /** @var string $filtroEstado */
        /** @var string $orden */
        /** @var string $tipoArticulo */
        /** @var string $destino */
        
        $types = \App\Services\PrestamosTable::TYPES;
        $columns = \App\Services\PrestamosTable::COLUMNS;
        $orders = \App\Services\MovimientosTable::ORDERS;

        $states = \App\Services\PrestamosTable::STATES;
        $activeFilters = array_filter([
            'filtroEstado' => isset($states[$filtroEstado]) ? 'Estado: '.$states[$filtroEstado] : null,
            'orden' => $orden !== \App\Services\MovimientosTable::DEFAULT_ORDER && isset($orders[$orden]) ? 'Orden: '.$orders[$orden] : null,
            'tipoArticulo' => isset($types[$tipoArticulo]) ? 'Tipo de activo: '.$types[$tipoArticulo] : null,
            'desde' => $desde !== '' ? 'Desde: '.$desde : null,
            'hasta' => $hasta !== '' ? 'Hasta: '.$hasta : null,
            'destino' => isset($destinationOptions[$destino]) ? 'Departamento destino: '.$destinationOptions[$destino] : null,
        ]);
    @endphp

    <x-data-table id="prestamos" label="Listado de préstamos" :columns="$columns"
        :show-columns="false" :sortable="false" :show-actions="false"
        :collapsible-filters="true" :active-filter-count="count($activeFilters)"
        :export-disabled="$filterErrors->isNotEmpty()" search-label="Buscar préstamos"
        search-placeholder="Activo, código, persona, departamento o usuario...">
        <x-slot:filters>
            <x-searchable-select id="prestamos-filter-filtroEstado" label="Estado"
                :options="$states" model="filtroEstado" all-label="Todos"
                :error-id="$filterErrors->has('filtroEstado') ? 'prestamos-filter-error' : null" />
            <x-searchable-select id="prestamos-filter-tipoArticulo" label="Tipo de activo"
                :options="$types" model="tipoArticulo" all-label="Todos"
                :error-id="$filterErrors->has('tipoArticulo') ? 'prestamos-filter-error' : null" />
            <x-searchable-select id="prestamos-filter-destino" label="Departamento destino"
                :options="$destinationOptions" model="destino" all-label="Todos"
                :error-id="$filterErrors->has('destino') ? 'prestamos-filter-error' : null" />
            <x-searchable-select id="prestamos-filter-orden" label="Orden por fecha"
                :options="$orders" model="orden"
                :error-id="$filterErrors->has('orden') ? 'prestamos-filter-error' : null" />
            @foreach (['desde' => 'Desde', 'hasta' => 'Hasta'] as $field => $label)
                <label wire:key="prestamos-filter-{{ $field }}" class="text-sm font-medium text-muted">{{ $label }}
                    <input type="date" wire:model.live="{{ $field }}" @if ($filterErrors->has($field)) aria-invalid="true" aria-describedby="prestamos-filter-error" @endif
                        class="mt-1 min-h-11 w-full rounded-lg border border-line bg-surface px-3 text-sm text-ink">
                </label>
            @endforeach
        </x-slot:filters>
        @if (auth()->user()->can('movimientos.prestamos.exportar'))
            <x-slot:export>
                <x-table-export id="prestamos" :action="route('movimientos.prestamos.exportar')" :buscar="$buscar"
                    :visible-columns="array_keys($columns)" :export-filters="$filters" :show-date-fields="false" />
            </x-slot:export>
        @endif
        <x-slot:summary>
            @if ($filterErrors->isNotEmpty())
                <span id="prestamos-filter-error" class="text-red-700">{{ $filterErrors->first() }}</span>
            @else
                Mostrando {{ $prestamos->count() }} de {{ $prestamos->total() }} préstamos encontrados
            @endif
        </x-slot:summary>
        <x-slot:filterChips>
            @foreach ($activeFilters as $filter => $label)
                <button type="button" wire:key="prestamos-filter-chip-{{ $filter }}" wire:click="removeFilter('{{ $filter }}')"
                    wire:loading.attr="disabled" aria-label="Quitar filtro {{ $label }}"
                    class="inline-flex min-h-8 max-w-full cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-canvas px-2.5 py-1 text-left text-sm text-ink hover:bg-accent-soft disabled:opacity-50">
                    <span class="min-w-0 wrap-break-word">{{ $label }}</span>
                    <x-icon name="close" class="size-3.5" />
                </button>
            @endforeach
        </x-slot:filterChips>
        <x-slot:content>
            <div class="space-y-3 p-3 sm:p-4">
                @forelse ($prestamos as $prestamo)
                    @include('livewire.movimientos.prestamos.tarjeta-historial', ['prestamo' => $prestamo])
                @empty
                    <p class="rounded-xl border border-line bg-canvas px-4 py-10 text-center text-sm text-muted">
                        {{ $filterErrors->isNotEmpty() ? 'Corrija los filtros para ver los préstamos.' : 'No se encontraron préstamos.' }}
                    </p>
                @endforelse
            </div>
        </x-slot:content>
        <x-slot:pagination>
            <x-table-pagination :paginator="$prestamos" label="Paginación de préstamos" />
        </x-slot:pagination>
    </x-data-table>

    @if ($reserva)
        @include('livewire.movimientos.prestamos.firma')
    @elseif ($mostrarModal)
        @include('livewire.movimientos.prestamos.modal')
    @endif
</div>
