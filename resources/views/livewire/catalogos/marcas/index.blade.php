<div>

    <x-page-header class="mb-6" section="Catálogos" icon="brand"
        title="Marcas" description="Administración de marcas utilizadas en el inventario.">
        <x-slot:actions>
            @if (auth()->user()->can('catalogos.marcas.crear'))
                <button
                    type="button"
                    wire:click="crearMarca"
                    class="primary-button"
                >
                    + Nueva marca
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
        $statusOptions = ['activo' => 'Activas', 'inactivo' => 'Inactivas'];
        $activeStatus = $statusOptions[$filtroEstado] ?? null;
    @endphp

    <x-data-table
        id="marcas"
        label="Tabla de marcas"
        :columns="\App\Services\MarcasTable::COLUMNS"
        :visible-columns="$visibleColumns"
        :sort-column="$sortColumn"
        :sort-direction="$sortDirection"
        search-label="Buscar marca"
        search-placeholder="Nombre de la marca..."
        default-order-label="orden por nombre"
        :collapsible-filters="true"
        :active-filter-count="$activeStatus === null ? 0 : 1"
    >
        @if (auth()->user()->can('catalogos.marcas.exportar'))
            <x-slot:export>
                <x-table-export id="marcas" :action="route('catalogos.marcas.exportar')"
                    :buscar="$buscar" :sort-column="$sortColumn" :sort-direction="$sortDirection"
                    :visible-columns="$visibleColumns" :export-filters="['filtroEstado' => $filtroEstado]" />
            </x-slot:export>
        @endif
        <x-slot:filters>
            <x-searchable-select id="marcas-filter-filtroEstado" label="Estado"
                :options="$statusOptions" model="filtroEstado" all-label="Todos" class="sm:col-span-2" />
        </x-slot:filters>
        <x-slot:summary>
            Mostrando {{ $marcas->count() }} de {{ $marcas->total() }} marcas encontradas
        </x-slot:summary>

        <x-slot:filterChips>
            @if ($activeStatus !== null)
                <button type="button" wire:key="marcas-filter-chip-estado" wire:click="removeStatusFilter"
                    wire:loading.attr="disabled" aria-label="Quitar filtro Estado: {{ $activeStatus }}"
                    class="inline-flex min-h-8 max-w-full cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-canvas px-2.5 py-1 text-left text-sm text-ink hover:bg-accent-soft disabled:opacity-50">
                    <span class="min-w-0 wrap-break-word">Estado: {{ $activeStatus }}</span>
                    <x-icon name="close" class="size-3.5" />
                </button>
            @endif
        </x-slot:filterChips>

        @forelse ($marcas as $marca)
            <tr wire:key="marcas-row-{{ $marca->id }}" class="hover:bg-table-hover">
                @foreach (\App\Services\MarcasTable::values($marca) as $column => $value)
                    @continue(! in_array($column, $visibleColumns, true))
                    <td wire:key="marcas-cell-{{ $marca->id }}-{{ $column }}" class="px-4 py-3 text-ink">
                        @if ($column === 'activo')
                            <span @class(['rounded-full px-3 py-1 text-xs font-medium', 'bg-green-50 text-green-700' => $marca->activo, 'bg-red-50 text-red-700' => ! $marca->activo])>
                                {{ $value }}
                            </span>
                        @else
                            {{ $value }}
                        @endif
                    </td>
                @endforeach
                <td class="px-4 py-2 text-right">
                    <div class="flex justify-end gap-1">
                        @if (auth()->user()->can('catalogos.marcas.editar'))
                            <button type="button" wire:click="editarMarca({{ $marca->id }})" class="icon-button text-accent-ink"
                                title="Editar marca" aria-label="Editar marca {{ $marca->nombre }}"><x-icon name="edit" /></button>
                        @endif
                        @if (auth()->user()->can($marca->activo ? 'catalogos.marcas.desactivar' : 'catalogos.marcas.activar'))
                            <button type="button" wire:click="cambiarEstado({{ $marca->id }})" wire:loading.attr="disabled"
                                wire:confirm="¿Desea {{ $marca->activo ? 'desactivar' : 'activar' }} la marca {{ $marca->nombre }}?"
                                class="icon-button {{ $marca->activo ? 'text-red-600' : 'text-green-700' }} disabled:opacity-50"
                                title="{{ $marca->activo ? 'Desactivar marca' : 'Activar marca' }}"
                                aria-label="{{ $marca->activo ? 'Desactivar' : 'Activar' }} marca {{ $marca->nombre }}"><x-icon name="power" /></button>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="{{ count($visibleColumns) + 1 }}" class="px-6 py-12 text-center text-muted">No se encontraron marcas registradas.</td></tr>
        @endforelse

        <x-slot:pagination>
            <x-table-pagination :paginator="$marcas" label="Paginación de marcas" />
        </x-slot:pagination>
    </x-data-table>

    @if ($mostrarModal)
        @include('livewire.catalogos.marcas.modal')
    @endif
</div>
