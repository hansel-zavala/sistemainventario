<div>

    <x-page-header class="mb-6" section="Catálogos" icon="building"
        title="Departamentos" description="Administración de departamentos de procedencia.">
        <x-slot:actions>
            @if (auth()->user()->can('catalogos.departamentos.crear'))
                <button
                    type="button"
                    wire:click="crearDepartamento"
                    class="primary-button"
                >
                    + Nuevo departamento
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
        id="departamentos"
        label="Tabla de departamentos"
        :columns="\App\Services\DepartamentosTable::COLUMNS"
        :visible-columns="$visibleColumns"
        :sort-column="$sortColumn"
        :sort-direction="$sortDirection"
        search-label="Buscar departamento"
        search-placeholder="Nombre o sigla del departamento..."
        default-order-label="orden por nombre"
        :collapsible-filters="true"
        :active-filter-count="$activeStatus === null ? 0 : 1"
    >
        @if (auth()->user()->can('catalogos.departamentos.exportar'))
            <x-slot:export>
                <x-table-export id="departamentos" :action="route('catalogos.departamentos.exportar')"
                    :buscar="$buscar" :sort-column="$sortColumn" :sort-direction="$sortDirection"
                    :visible-columns="$visibleColumns" :export-filters="['filtroEstado' => $filtroEstado]" />
            </x-slot:export>
        @endif
        <x-slot:filters>
            <x-searchable-select id="departamentos-filter-filtroEstado" label="Estado"
                :options="$statusOptions" model="filtroEstado" all-label="Todos" class="sm:col-span-2" />
        </x-slot:filters>
        <x-slot:summary>
            Mostrando {{ $departamentos->count() }} de {{ $departamentos->total() }} departamentos encontrados
        </x-slot:summary>

        <x-slot:filterChips>
            @if ($activeStatus !== null)
                <button type="button" wire:key="departamentos-filter-chip-estado" wire:click="removeStatusFilter"
                    wire:loading.attr="disabled" aria-label="Quitar filtro Estado: {{ $activeStatus }}"
                    class="inline-flex min-h-8 max-w-full cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-canvas px-2.5 py-1 text-left text-sm text-ink hover:bg-accent-soft disabled:opacity-50">
                    <span class="min-w-0 wrap-break-word">Estado: {{ $activeStatus }}</span>
                    <x-icon name="close" class="size-3.5" />
                </button>
            @endif
        </x-slot:filterChips>

        @forelse ($departamentos as $departamento)
            <tr wire:key="departamentos-row-{{ $departamento->id }}" class="hover:bg-table-hover">
                @foreach (\App\Services\DepartamentosTable::values($departamento) as $column => $value)
                    @continue(! in_array($column, $visibleColumns, true))
                    <td wire:key="departamentos-cell-{{ $departamento->id }}-{{ $column }}" class="px-4 py-3 text-ink">
                        @if ($column === 'activo')
                            <span @class(['rounded-full px-3 py-1 text-xs font-medium', 'bg-green-50 text-green-700' => $departamento->activo, 'bg-red-50 text-red-700' => ! $departamento->activo])>
                                {{ $value }}
                            </span>
                        @else
                            {{ $value }}
                        @endif
                    </td>
                @endforeach
                <td class="px-4 py-2 text-right">
                    <div class="flex justify-end gap-1">
                        @if (auth()->user()->can('catalogos.departamentos.editar'))
                            <button type="button" wire:click="editarDepartamento({{ $departamento->id }})" class="icon-button text-accent-ink"
                                title="Editar departamento" aria-label="Editar departamento {{ $departamento->nombre }}"><x-icon name="edit" /></button>
                        @endif
                        @if (auth()->user()->can($departamento->activo ? 'catalogos.departamentos.desactivar' : 'catalogos.departamentos.activar'))
                            <button type="button" wire:click="cambiarEstado({{ $departamento->id }})" wire:loading.attr="disabled"
                                wire:confirm="¿Desea {{ $departamento->activo ? 'desactivar' : 'activar' }} el departamento {{ $departamento->nombre }}?"
                                class="icon-button {{ $departamento->activo ? 'text-red-600' : 'text-green-700' }} disabled:opacity-50"
                                title="{{ $departamento->activo ? 'Desactivar departamento' : 'Activar departamento' }}"
                                aria-label="{{ $departamento->activo ? 'Desactivar' : 'Activar' }} departamento {{ $departamento->nombre }}"><x-icon name="power" /></button>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="{{ count($visibleColumns) + 1 }}" class="px-6 py-12 text-center text-muted">No se encontraron departamentos registrados.</td></tr>
        @endforelse

        <x-slot:pagination>
            <x-table-pagination :paginator="$departamentos" label="Paginación de departamentos" />
        </x-slot:pagination>
    </x-data-table>

    @if ($mostrarModal)
        @include('livewire.catalogos.departamentos.modal')
    @endif
</div>
