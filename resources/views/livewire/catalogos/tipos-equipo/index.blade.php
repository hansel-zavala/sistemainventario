<div>

    <x-page-header class="mb-6" section="Catálogos" icon="devices"
        title="Tipos de equipo" description="Administración de los tipos de equipos tecnológicos.">
        <x-slot:actions>
            @if (auth()->user()->can('catalogos.tipos-equipo.crear'))
                <button
                    type="button"
                    wire:click="crearTipoEquipo"
                    class="primary-button"
                >
                    + Nuevo tipo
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
        $statusOptions = ['activo' => 'Activos', 'inactivo' => 'Inactivos'];
        $activeStatus = $statusOptions[$filtroEstado] ?? null;
    @endphp

    <x-data-table
        id="tipos-equipo"
        label="Tabla de tipos de equipo"
        :columns="\App\Services\TiposEquipoTable::COLUMNS"
        :visible-columns="$visibleColumns"
        :sort-column="$sortColumn"
        :sort-direction="$sortDirection"
        search-label="Buscar tipo de equipo"
        search-placeholder="Nombre del tipo de equipo..."
        default-order-label="orden por nombre"
        :collapsible-filters="true"
        :active-filter-count="$activeStatus === null ? 0 : 1"
    >
        @if (auth()->user()->can('catalogos.tipos-equipo.exportar'))
            <x-slot:export>
                <x-table-export id="tipos-equipo" :action="route('catalogos.tipos-equipo.exportar')"
                    :buscar="$buscar" :sort-column="$sortColumn" :sort-direction="$sortDirection"
                    :visible-columns="$visibleColumns" :export-filters="['filtroEstado' => $filtroEstado]" />
            </x-slot:export>
        @endif
        <x-slot:filters>
            <x-searchable-select id="tipos-equipo-filter-filtroEstado" label="Estado"
                :options="$statusOptions" model="filtroEstado" all-label="Todos" class="sm:col-span-2" />
        </x-slot:filters>
        <x-slot:summary>
            Mostrando {{ $tiposEquipo->count() }} de {{ $tiposEquipo->total() }} tipos de equipo encontrados
        </x-slot:summary>

        <x-slot:filterChips>
            @if ($activeStatus !== null)
                <button type="button" wire:key="tipos-equipo-filter-chip-estado" wire:click="removeStatusFilter"
                    wire:loading.attr="disabled" aria-label="Quitar filtro Estado: {{ $activeStatus }}"
                    class="inline-flex min-h-8 max-w-full cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-canvas px-2.5 py-1 text-left text-sm text-ink hover:bg-accent-soft disabled:opacity-50">
                    <span class="min-w-0 wrap-break-word">Estado: {{ $activeStatus }}</span>
                    <x-icon name="close" class="size-3.5" />
                </button>
            @endif
        </x-slot:filterChips>

        @forelse ($tiposEquipo as $tipoEquipo)
            <tr wire:key="tipos-equipo-row-{{ $tipoEquipo->id }}" class="hover:bg-table-hover">
                @foreach (\App\Services\TiposEquipoTable::values($tipoEquipo) as $column => $value)
                    @continue(! in_array($column, $visibleColumns, true))
                    <td wire:key="tipos-equipo-cell-{{ $tipoEquipo->id }}-{{ $column }}" class="px-4 py-3 text-ink">
                        @if ($column === 'activo')
                            <span @class(['rounded-full px-3 py-1 text-xs font-medium', 'bg-green-50 text-green-700' => $tipoEquipo->activo, 'bg-red-50 text-red-700' => ! $tipoEquipo->activo])>
                                {{ $value }}
                            </span>
                        @else
                            {{ $value }}
                        @endif
                    </td>
                @endforeach
                <td class="px-4 py-2 text-right">
                    <div class="flex justify-end gap-1">
                        @if (auth()->user()->can('catalogos.tipos-equipo.editar'))
                            <button type="button" wire:click="editarTipoEquipo({{ $tipoEquipo->id }})" class="icon-button text-accent-ink"
                                title="Editar tipo de equipo" aria-label="Editar tipo de equipo {{ $tipoEquipo->nombre }}"><x-icon name="edit" /></button>
                        @endif
                        @if (auth()->user()->can($tipoEquipo->activo ? 'catalogos.tipos-equipo.desactivar' : 'catalogos.tipos-equipo.activar'))
                            <button type="button" wire:click="cambiarEstado({{ $tipoEquipo->id }})" wire:loading.attr="disabled"
                                wire:confirm="¿Desea {{ $tipoEquipo->activo ? 'desactivar' : 'activar' }} el tipo de equipo {{ $tipoEquipo->nombre }}?"
                                class="icon-button {{ $tipoEquipo->activo ? 'text-red-600' : 'text-green-700' }} disabled:opacity-50"
                                title="{{ $tipoEquipo->activo ? 'Desactivar tipo de equipo' : 'Activar tipo de equipo' }}"
                                aria-label="{{ $tipoEquipo->activo ? 'Desactivar' : 'Activar' }} tipo de equipo {{ $tipoEquipo->nombre }}"><x-icon name="power" /></button>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="{{ count($visibleColumns) + 1 }}" class="px-6 py-12 text-center text-muted">No se encontraron tipos de equipo registrados.</td></tr>
        @endforelse

        <x-slot:pagination>
            <x-table-pagination :paginator="$tiposEquipo" label="Paginación de tipos de equipo" />
        </x-slot:pagination>
    </x-data-table>

    @if ($mostrarModal)
        @include('livewire.catalogos.tipos-equipo.modal')
    @endif
</div>
