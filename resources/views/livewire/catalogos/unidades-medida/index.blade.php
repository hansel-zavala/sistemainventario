<div>

    <x-page-header class="mb-6" section="Catálogos" icon="ruler"
        title="Unidades de medida" description="Administración de unidades utilizadas en herramientas e insumos.">
        <x-slot:actions>
            @if (auth()->user()->can('catalogos.unidades-medida.crear'))
                <button
                    type="button"
                    wire:click="crearUnidadMedida"
                    class="primary-button"
                >
                    + Nueva unidad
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
        id="unidades-medida"
        label="Tabla de unidades de medida"
        :columns="\App\Services\UnidadesMedidaTable::COLUMNS"
        :visible-columns="$visibleColumns"
        :sort-column="$sortColumn"
        :sort-direction="$sortDirection"
        search-label="Buscar unidad"
        search-placeholder="Nombre o abreviatura de la unidad..."
        default-order-label="orden por singular"
        :collapsible-filters="true"
        :active-filter-count="$activeStatus === null ? 0 : 1"
    >
        @if (auth()->user()->can('catalogos.unidades-medida.exportar'))
            <x-slot:export>
                <x-table-export id="unidades-medida" :action="route('catalogos.unidades-medida.exportar')"
                    :buscar="$buscar" :sort-column="$sortColumn" :sort-direction="$sortDirection"
                    :visible-columns="$visibleColumns" :export-filters="['filtroEstado' => $filtroEstado]" />
            </x-slot:export>
        @endif
        <x-slot:filters>
            <x-searchable-select id="unidades-medida-filter-filtroEstado" label="Estado"
                :options="$statusOptions" model="filtroEstado" all-label="Todos" class="sm:col-span-2" />
        </x-slot:filters>
        <x-slot:summary>
            Mostrando {{ $unidades->count() }} de {{ $unidades->total() }} unidades encontradas
        </x-slot:summary>

        <x-slot:filterChips>
            @if ($activeStatus !== null)
                <button type="button" wire:key="unidades-medida-filter-chip-estado" wire:click="removeStatusFilter"
                    wire:loading.attr="disabled" aria-label="Quitar filtro Estado: {{ $activeStatus }}"
                    class="inline-flex min-h-8 max-w-full cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-canvas px-2.5 py-1 text-left text-sm text-ink hover:bg-accent-soft disabled:opacity-50">
                    <span class="min-w-0 wrap-break-word">Estado: {{ $activeStatus }}</span>
                    <x-icon name="close" class="size-3.5" />
                </button>
            @endif
        </x-slot:filterChips>

        @forelse ($unidades as $unidad)
            <tr wire:key="unidades-medida-row-{{ $unidad->id }}" class="hover:bg-table-hover">
                @foreach (\App\Services\UnidadesMedidaTable::values($unidad) as $column => $value)
                    @continue(! in_array($column, $visibleColumns, true))
                    <td wire:key="unidades-medida-cell-{{ $unidad->id }}-{{ $column }}" class="px-4 py-3 text-ink">
                        @if ($column === 'activo')
                            <span @class(['rounded-full px-3 py-1 text-xs font-medium', 'bg-green-50 text-green-700' => $unidad->activo, 'bg-red-50 text-red-700' => ! $unidad->activo])>
                                {{ $value }}
                            </span>
                        @else
                            {{ $value }}
                        @endif
                    </td>
                @endforeach
                <td class="px-4 py-2 text-right">
                    <div class="flex justify-end gap-1">
                        @if (auth()->user()->can('catalogos.unidades-medida.editar'))
                            <button type="button" wire:click="editarUnidadMedida({{ $unidad->id }})" class="icon-button text-accent-ink"
                                title="Editar unidad" aria-label="Editar unidad {{ $unidad->nombre_singular }}"><x-icon name="edit" /></button>
                        @endif
                        @if (auth()->user()->can($unidad->activo ? 'catalogos.unidades-medida.desactivar' : 'catalogos.unidades-medida.activar'))
                            <button type="button" wire:click="cambiarEstado({{ $unidad->id }})" wire:loading.attr="disabled"
                                wire:confirm="¿Desea {{ $unidad->activo ? 'desactivar' : 'activar' }} la unidad {{ $unidad->nombre_singular }}?"
                                class="icon-button {{ $unidad->activo ? 'text-red-600' : 'text-green-700' }} disabled:opacity-50"
                                title="{{ $unidad->activo ? 'Desactivar unidad' : 'Activar unidad' }}"
                                aria-label="{{ $unidad->activo ? 'Desactivar' : 'Activar' }} unidad {{ $unidad->nombre_singular }}"><x-icon name="power" /></button>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="{{ count($visibleColumns) + 1 }}" class="px-6 py-12 text-center text-muted">No se encontraron unidades registradas.</td></tr>
        @endforelse

        <x-slot:pagination>
            <x-table-pagination :paginator="$unidades" label="Paginación de unidades de medida" />
        </x-slot:pagination>
    </x-data-table>

    @if ($mostrarModal)
        @include('livewire.catalogos.unidades-medida.modal')
    @endif
</div>
