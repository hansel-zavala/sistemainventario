<div class="space-y-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-ink">Servicio</h1>
            <p class="mt-1 text-sm text-muted">Registra el trabajo de Informática y emite la hoja de servicio.</p>
        </div>
        <button type="button" wire:click="nuevaHoja" wire:loading.attr="disabled" wire:target="nuevaHoja" aria-haspopup="dialog" class="primary-button rounded-full">
            <x-icon name="plus" class="size-4" /> Nueva hoja de servicio
        </button>
    </header>

    @if ($servicioGuardado)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
            <p role="status" class="flex items-center gap-2"><x-icon name="check" class="size-4" /> Hoja {{ $servicioGuardado->folio() }} registrada.</p>
            <a href="{{ route('taller.servicio.imprimir', $servicioGuardado) }}" class="secondary-button rounded-full">
                <x-icon name="printer" class="size-4" /> Ver e imprimir copias
            </a>
        </div>
    @endif

    @php
        $columns = \App\Services\ServiciosTallerTable::COLUMNS;
        $filterLabels = ['departamento' => $columns['departamento'], 'tecnico' => $columns['tecnico'], 'desde' => 'Desde', 'hasta' => 'Hasta'];
        $activeFilters = array_filter($filters, static fn (string $value): bool => $value !== '');
    @endphp

    <x-data-table id="servicios-taller" label="Hojas de servicio" :columns="$columns"
        :visible-columns="$visibleColumns" :sort-column="$sortColumn" :sort-direction="$sortDirection"
        :collapsible-filters="true" :active-filter-count="count($activeFilters)" :export-disabled="$filterErrors->isNotEmpty()"
        default-order-label="hojas más recientes" search-label="Buscar hojas de servicio" search-placeholder="Folio, departamento, usuario o inventario...">
        <x-slot:filters>
            @foreach ($opciones as $field => $options)
                <x-searchable-select wire:key="servicios-taller-filter-{{ $field }}" id="servicios-taller-filter-{{ $field }}"
                    :label="$filterLabels[$field]" :options="$options" :model="$field" all-label="Todos" />
            @endforeach
            <x-table-date-filters id="servicios-taller" :errors="$filterErrors" date-label="fecha de entrega" />
        </x-slot:filters>

        <x-slot:export>
            <x-table-export id="servicios-taller" :action="route('taller.servicio.exportar')" :buscar="$buscar"
                :visible-columns="$visibleColumns" :sort-column="$sortColumn" :sort-direction="$sortDirection"
                :export-filters="$filters" :show-date-fields="false" />
        </x-slot:export>

        <x-slot:summary>
            @if ($filterErrors->isNotEmpty())
                <span class="text-red-700">{{ $filterErrors->first() }}</span>
            @else
                Mostrando {{ $servicios->count() }} de {{ $servicios->total() }} hojas encontradas
            @endif
        </x-slot:summary>

        <x-slot:filterChips>
            @foreach ($activeFilters as $field => $value)
                <button type="button" wire:key="servicios-taller-chip-{{ $field }}" wire:click="removeFilter('{{ $field }}')"
                    wire:loading.attr="disabled" aria-label="Quitar filtro {{ $filterLabels[$field] }}: {{ $value }}"
                    class="inline-flex min-h-8 max-w-full cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-canvas px-2.5 py-1 text-left text-sm text-ink hover:bg-accent-soft disabled:opacity-50">
                    <span class="min-w-0 wrap-break-word">{{ $filterLabels[$field] }}: {{ $value }}</span>
                    <x-icon name="close" class="size-3.5" />
                </button>
            @endforeach
        </x-slot:filterChips>

        @forelse ($servicios as $servicio)
            @php($values = \App\Services\ServiciosTallerTable::values($servicio))
            <tr wire:key="servicio-{{ $servicio->id }}" class="hover:bg-canvas/60 focus-within:bg-canvas/60">
                @foreach ($visibleColumns as $column)
                    <td wire:key="servicio-{{ $servicio->id }}-{{ $column }}" @class([
                        'px-4 py-3 text-sm text-ink', 'font-semibold tabular-nums' => $column === 'folio',
                        'whitespace-nowrap tabular-nums' => $column === 'entrega',
                    ])>
                        {{ $values[$column] }}
                        @if ($column === 'folio' && $servicio->ingreso)
                            <span class="mt-1 block text-xs font-normal text-muted">Ingreso {{ $servicio->ingreso->folio }}</span>
                        @endif
                    </td>
                @endforeach
                <td class="px-4 py-3 text-right">
                    <a href="{{ route('taller.servicio.imprimir', $servicio) }}" class="icon-button rounded-full" aria-label="Ver e imprimir hoja {{ $servicio->folio() }}" title="Ver e imprimir hoja">
                        <x-icon name="printer" />
                    </a>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ count($visibleColumns) + 1 }}" class="px-4 py-10 text-center text-sm text-muted">
                    @if ($filterErrors->isNotEmpty())
                        Corrija los filtros para ver las hojas de servicio.
                    @elseif ($activeFilters !== [] || filled(trim($buscar)))
                        No se encontraron hojas de servicio con estos filtros.
                    @else
                        Todavía no hay hojas de servicio.
                    @endif
                </td>
            </tr>
        @endforelse
        <x-slot:pagination>
            <x-table-pagination :paginator="$servicios" label="Paginación de hojas de servicio" />
        </x-slot:pagination>
    </x-data-table>

    @if ($token !== null)
        @include('livewire.taller.servicio.modal')
    @endif
</div>
