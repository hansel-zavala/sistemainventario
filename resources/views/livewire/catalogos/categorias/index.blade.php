<div>

    <x-page-header class="mb-6" section="Catálogos" icon="tag"
        title="Categorías" description="Administración de categorías del inventario.">
        <x-slot:actions>
            @if (auth()->user()->can('catalogos.categorias.crear'))
                <button
                    type="button"
                    wire:click="crearCategoria"
                    class="primary-button"
                >
                    + Nueva categoría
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
        $filterFields = [
            'filtroTipo' => ['label' => 'Aplica a', 'options' => \App\Services\CategoriasTable::TYPES, 'value' => $filtroTipo],
            'filtroEstado' => ['label' => 'Estado', 'options' => ['activo' => 'Activas', 'inactivo' => 'Inactivas'], 'value' => $filtroEstado],
        ];
        $activeFilters = array_filter($filterFields, fn ($field) => isset($field['options'][$field['value']]));
    @endphp

    <x-data-table
        id="categorias"
        label="Tabla de categorías"
        :columns="\App\Services\CategoriasTable::COLUMNS"
        :visible-columns="$visibleColumns"
        :sort-column="$sortColumn"
        :sort-direction="$sortDirection"
        search-label="Buscar categoría"
        search-placeholder="Nombre de categoría..."
        default-order-label="orden por nombre"
        :collapsible-filters="true"
        :active-filter-count="count($activeFilters)"
    >
        @if (auth()->user()->can('catalogos.categorias.exportar'))
            <x-slot:export>
                <x-table-export id="categorias" :action="route('catalogos.categorias.exportar')"
                    :buscar="$buscar" :sort-column="$sortColumn" :sort-direction="$sortDirection"
                    :visible-columns="$visibleColumns" :export-filters="['filtroEstado' => $filtroEstado, 'filtroTipo' => $filtroTipo]" />
            </x-slot:export>
        @endif
        <x-slot:filters>
            @foreach ($filterFields as $name => $field)
                <x-searchable-select wire:key="categorias-filter-{{ $name }}" id="categorias-filter-{{ $name }}"
                    :label="$field['label']" :options="$field['options']" :model="$name" all-label="Todos" />
            @endforeach
        </x-slot:filters>
        <x-slot:summary>
            Mostrando {{ $categorias->count() }} de {{ $categorias->total() }} categorías encontradas
        </x-slot:summary>

        <x-slot:filterChips>
            @foreach ($activeFilters as $name => $field)
                @php
                    $chipLabel = $field['label'].': '.$field['options'][$field['value']];
                @endphp
                <button type="button" wire:key="categorias-filter-chip-{{ $name }}" wire:click="removeFilter('{{ $name }}')"
                    wire:loading.attr="disabled" aria-label="Quitar filtro {{ $chipLabel }}"
                    class="inline-flex min-h-8 max-w-full cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-canvas px-2.5 py-1 text-left text-sm text-ink hover:bg-accent-soft disabled:opacity-50">
                    <span class="min-w-0 wrap-break-word">{{ $chipLabel }}</span>
                    <x-icon name="close" class="size-3.5" />
                </button>
            @endforeach
        </x-slot:filterChips>

        @forelse ($categorias as $categoria)
            <tr wire:key="categorias-row-{{ $categoria->id }}" class="hover:bg-table-hover">
                @foreach (\App\Services\CategoriasTable::values($categoria) as $column => $value)
                    @continue(! in_array($column, $visibleColumns, true))
                    <td wire:key="categorias-cell-{{ $categoria->id }}-{{ $column }}" class="px-4 py-3 text-ink">
                        @if ($column === 'activo')
                            <span @class(['rounded-full px-3 py-1 text-xs font-medium', 'bg-green-50 text-green-700' => $categoria->activo, 'bg-red-50 text-red-700' => ! $categoria->activo])>
                                {{ $value }}
                            </span>
                        @else
                            {{ $value }}
                        @endif
                    </td>
                @endforeach
                <td class="px-4 py-2 text-right">
                    <div class="flex justify-end gap-1">
                        @if (auth()->user()->can('catalogos.categorias.editar'))
                            <button type="button" wire:click="editarCategoria({{ $categoria->id }})" class="icon-button text-accent-ink"
                                title="Editar categoría" aria-label="Editar categoría {{ $categoria->nombre }}"><x-icon name="edit" /></button>
                        @endif
                        @if (auth()->user()->can($categoria->activo ? 'catalogos.categorias.desactivar' : 'catalogos.categorias.activar'))
                            <button type="button" wire:click="cambiarEstado({{ $categoria->id }})" wire:loading.attr="disabled"
                                wire:confirm="¿Desea {{ $categoria->activo ? 'desactivar' : 'activar' }} la categoría {{ $categoria->nombre }}?"
                                class="icon-button {{ $categoria->activo ? 'text-red-600' : 'text-green-700' }} disabled:opacity-50"
                                title="{{ $categoria->activo ? 'Desactivar categoría' : 'Activar categoría' }}"
                                aria-label="{{ $categoria->activo ? 'Desactivar' : 'Activar' }} categoría {{ $categoria->nombre }}"><x-icon name="power" /></button>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="{{ count($visibleColumns) + 1 }}" class="px-6 py-12 text-center text-muted">No se encontraron categorías.</td></tr>
        @endforelse

        <x-slot:pagination>
            <x-table-pagination :paginator="$categorias" label="Paginación de categorías" />
        </x-slot:pagination>
    </x-data-table>

    @if ($mostrarModal)
        @include('livewire.catalogos.categorias.modal')
    @endif
</div>
