@props([
    'id',
    'columns',
    'visibleColumns' => null,
    'sortColumn' => '',
    'sortDirection' => '',
    'label' => 'Tabla de datos',
    'searchLabel' => 'Buscar',
    'searchPlaceholder' => 'Buscar...',
    'showSearch' => true,
    'showColumns' => true,
    'persistLocal' => true,
    'sortable' => true,
    'showActions' => true,
    'actionsLabel' => 'Acciones',
    'defaultOrderLabel' => 'ingresos más recientes',
    'collapsibleFilters' => false,
    'activeFilterCount' => 0,
    'exportDisabled' => false,
])

@php
    $visibleColumns ??= array_keys($columns);
@endphp

<section {{ $attributes->class(['rounded-xl border border-line bg-surface shadow-sm'])->merge(['aria-label' => $label]) }}
    id="{{ $id }}"
    x-data="{ menu: '' }"
    @if ($showColumns && $persistLocal)
        data-storage-key="{{ $id }}.visibleColumns"
        x-init="(() => {
            const storageKey = $el.dataset.storageKey;

            try {
                const saved = JSON.parse(localStorage.getItem(storageKey));
                if (Array.isArray(saved)) $wire.setVisibleColumns(saved);
            } catch {}

            $watch('$wire.visibleColumns', value => {
                try { localStorage.setItem(storageKey, JSON.stringify(value)); } catch {}
            });
        })()"
    @endif
    @keydown.escape.window="menu = ''">
    <div class="relative flex flex-col gap-3 border-b border-line p-4 sm:flex-row sm:items-center sm:justify-between">
        @if ($showSearch)
            <div @class(['relative w-full', 'sm:flex-1' => $collapsibleFilters && isset($filters), 'sm:max-w-sm' => ! $collapsibleFilters || ! isset($filters)])>
                <label for="{{ $id }}-search" class="sr-only">{{ $searchLabel }}</label>
                <x-icon name="search" class="pointer-events-none absolute top-3 left-3 text-muted" />
                <input id="{{ $id }}-search" type="search" maxlength="200" wire:model.live.debounce.300ms="buscar"
                    placeholder="{{ $searchPlaceholder }}"
                    class="min-h-11 w-full rounded-lg border border-field-border bg-field pr-3 pl-10 text-sm">
            </div>
        @endif
        <div class="flex flex-wrap gap-2">
            @if ($collapsibleFilters && isset($filters))
                <div class="lg:relative" @click.outside="if (menu === 'filters') menu = ''"
                    @keydown.escape="if (menu === 'filters') $refs.filtersButton.focus({ preventScroll: true })">
                    <button type="button" class="secondary-button" x-ref="filtersButton"
                        @click="menu = menu === 'filters' ? '' : 'filters'"
                        aria-expanded="false" :aria-expanded="menu === 'filters'" aria-controls="{{ $id }}-filters"
                        aria-label="{{ $activeFilterCount ? 'Filtros, '.$activeFilterCount.($activeFilterCount === 1 ? ' activo' : ' activos') : 'Filtros' }}">
                        <x-icon name="columns" /> Filtros
                        @if ($activeFilterCount)
                            <span aria-hidden="true" class="rounded-full bg-accent-soft px-2 py-0.5 text-xs font-semibold text-accent-ink">{{ $activeFilterCount }}</span>
                        @endif
                    </button>
                    <div id="{{ $id }}-filters" x-show="menu === 'filters'" style="display: none"
                        role="region" aria-labelledby="{{ $id }}-filters-title"
                        class="absolute inset-x-4 top-full z-30 mt-2 max-h-[50dvh] overflow-y-auto rounded-xl border border-line bg-surface p-4 text-ink shadow-xl lg:left-auto lg:right-0 lg:w-96">
                        <h2 id="{{ $id }}-filters-title" class="mb-3 text-sm font-semibold">Filtros</h2>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">{{ $filters }}</div>
                        <div class="mt-4 flex justify-end">
                            <button type="button" wire:click="clearFilters" wire:loading.attr="disabled" class="secondary-button">Limpiar filtros</button>
                        </div>
                    </div>
                </div>
            @endif
            @if ($showColumns)
                <div class="sm:relative" @click.outside="if (menu === 'columns') menu = ''">
                    <button type="button" class="secondary-button" @click="menu = menu === 'columns' ? '' : 'columns'"
                        :aria-expanded="menu === 'columns'" aria-controls="{{ $id }}-columns">
                        <x-icon name="columns" /> Columnas
                    </button>
                    <div id="{{ $id }}-columns" x-show="menu === 'columns'" style="display:none"
                        class="absolute inset-x-4 top-full z-20 mt-2 max-h-[50dvh] overflow-y-auto rounded-lg border border-line bg-surface py-2 shadow-lg sm:left-auto sm:right-0 sm:w-60">
                        <p class="border-b border-line px-4 pb-2 text-sm font-semibold">Mostrar columnas</p>
                        @foreach ($columns as $column => $label)
                            <label wire:key="{{ $id }}-column-option-{{ $column }}" class="flex min-h-11 cursor-pointer items-center gap-3 px-4 text-sm hover:bg-canvas">
                                <input type="checkbox" wire:click="toggleColumn({{ \Illuminate\Support\Js::from($column) }})"
                                    @checked(in_array($column, $visibleColumns, true))
                                    @disabled(count($visibleColumns) === 1 && in_array($column, $visibleColumns, true))
                                    wire:loading.attr="disabled" class="size-4 accent-accent">
                                {{ $label }}
                            </label>
                        @endforeach
                        <p class="px-4 pt-2 text-xs text-muted">Mantenga al menos una columna visible.</p>
                    </div>
                </div>
            @endif
            @isset($export)
                <div class="sm:relative" @click.outside="if (menu === 'export') menu = ''">
                    <button type="button" class="secondary-button disabled:cursor-not-allowed disabled:opacity-50" @disabled($exportDisabled) @click="menu = menu === 'export' ? '' : 'export'"
                        :aria-expanded="menu === 'export'" aria-controls="{{ $id }}-export">
                        <x-icon name="download" /> Exportar
                    </button>
                    <div id="{{ $id }}-export" x-show="menu === 'export' && ! @js($exportDisabled)" style="display:none"
                        class="absolute inset-x-4 top-full z-20 mt-2 rounded-lg border border-line bg-surface p-4 shadow-lg sm:left-auto sm:right-0 sm:w-72">
                        {{ $export }}
                    </div>
                </div>
            @endisset
        </div>
    </div>
    @if (isset($filters) && ! $collapsibleFilters)
        <div class="flex flex-wrap items-end gap-3 border-b border-line p-4">{{ $filters }}</div>
    @endif
    <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-2 text-xs text-muted">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-2" aria-live="polite">
            <span>{{ $summary ?? '' }}</span>
            {{ $filterChips ?? '' }}
        </div>
        <span wire:loading>Actualizando…</span>
    </div>
    @isset($content)
        {{ $content }}
    @else
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="border-y border-line bg-table-heading text-ink">
                <tr>
                    @foreach ($columns as $column => $label)
                        @if (in_array($column, $visibleColumns, true))
                            <th wire:key="{{ $id }}-heading-{{ $column }}" scope="col" class="px-4 py-2 text-left font-semibold"
                                aria-sort="{{ $sortable && $sortColumn === $column ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                @if ($sortable)
                                    <button type="button" wire:click="sortBy({{ \Illuminate\Support\Js::from($column) }})" class="inline-flex min-h-9 cursor-pointer items-center gap-2 whitespace-nowrap rounded hover:text-accent-ink"
                                        aria-label="Ordenar por {{ $label }}: {{ $sortColumn !== $column ? 'ascendente' : ($sortDirection === 'asc' ? 'descendente' : $defaultOrderLabel) }}">
                                        {{ $label }}
                                        <x-icon :name="$sortColumn === $column ? ($sortDirection === 'asc' ? 'arrow-up' : 'arrow-down') : 'sort'" class="size-4 {{ $sortColumn === $column ? 'text-accent-ink' : 'text-muted' }}" />
                                    </button>
                                @else
                                    {{ $label }}
                                @endif
                            </th>
                        @endif
                    @endforeach
                    @if ($showActions)
                        <th scope="col" class="px-4 py-3 text-right font-semibold">{{ $actionsLabel }}</th>
                    @endif
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                {{ $slot }}
            </tbody>
        </table>
    </div>
    @endisset
    @isset($pagination)
        <div class="border-t border-line px-4 py-4">{{ $pagination }}</div>
    @endisset
</section>
