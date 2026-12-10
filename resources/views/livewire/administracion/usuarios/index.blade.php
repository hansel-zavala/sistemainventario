

<div>

    <div class="mb-6 flex items-center justify-between">

        <div>
            <h1 class="text-2xl font-bold text-ink">
                Usuarios
            </h1>

            <p class="mt-1 text-sm text-muted">
                Administración de usuarios del sistema.
            </p>
        </div>

        <button
            type="button"
            wire:click="crearUsuario"
            class="rounded-full bg-accent px-4 py-2 font-medium text-on-accent hover:bg-accent-hover"
        >
            + Nuevo usuario
        </button>

    </div>


    @if (session()->has('mensaje'))

            <div class="mb-6 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-green-700">

                {{ session('mensaje') }}

            </div>

    @endif


    @php
        $filterFields = [
            'rol' => ['label' => 'Rol', 'options' => ['Administrador' => 'Administrador', 'Técnico' => 'Técnico'], 'value' => $rol],
            'estado' => ['label' => 'Estado', 'options' => ['activo' => 'Activos', 'inactivo' => 'Inactivos'], 'value' => $estado],
        ];
        $activeFilters = array_filter($filterFields, fn ($field) => isset($field['options'][$field['value']]));
    @endphp

    <x-data-table
        id="usuarios"
        label="Tabla de usuarios"
        :columns="\App\Services\UsuariosTable::COLUMNS"
        :visible-columns="$visibleColumns"
        :sort-column="$sortColumn"
        :sort-direction="$sortDirection"
        search-label="Buscar usuario"
        search-placeholder="Nombre o correo..."
        default-order-label="orden por nombre"
        :collapsible-filters="true"
        :active-filter-count="count($activeFilters)"
    >
        <x-slot:export>
            <x-table-export id="usuarios" :action="route('administracion.usuarios.exportar')"
                :buscar="$buscar" :sort-column="$sortColumn" :sort-direction="$sortDirection"
                :visible-columns="$visibleColumns" :export-filters="['estado' => $estado, 'rol' => $rol]" />
        </x-slot:export>
        <x-slot:filters>
            @foreach ($filterFields as $name => $field)
                <x-searchable-select wire:key="usuarios-filter-{{ $name }}" id="usuarios-filter-{{ $name }}"
                    :label="$field['label']" :options="$field['options']" :model="$name" all-label="Todos" />
            @endforeach
        </x-slot:filters>
        <x-slot:summary>
            Mostrando {{ $usuarios->count() }} de {{ $usuarios->total() }} usuarios encontrados
        </x-slot:summary>

        <x-slot:filterChips>
            @foreach ($activeFilters as $name => $field)
                @php
                    $chipLabel = $field['label'].': '.$field['options'][$field['value']];
                @endphp
                <button type="button" wire:key="usuarios-filter-chip-{{ $name }}" wire:click="removeFilter('{{ $name }}')"
                    wire:loading.attr="disabled" aria-label="Quitar filtro {{ $chipLabel }}"
                    class="inline-flex min-h-8 max-w-full cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-canvas px-2.5 py-1 text-left text-sm text-ink hover:bg-accent-soft disabled:opacity-50">
                    <span class="min-w-0 wrap-break-word">{{ $chipLabel }}</span>
                    <x-icon name="close" class="size-3.5" />
                </button>
            @endforeach
        </x-slot:filterChips>

        @forelse ($usuarios as $usuario)
            <tr wire:key="usuarios-row-{{ $usuario->id }}" class="hover:bg-table-hover">
                @foreach (\App\Services\UsuariosTable::values($usuario) as $column => $value)
                    @continue(! in_array($column, $visibleColumns, true))
                    <td wire:key="usuarios-cell-{{ $usuario->id }}-{{ $column }}" class="px-4 py-3 text-ink">
                        @if ($column === 'activo')
                            <span @class(['rounded-full px-3 py-1 text-xs font-medium', 'bg-green-50 text-green-700' => $usuario->activo, 'bg-red-50 text-red-700' => ! $usuario->activo])>
                                {{ $value }}
                            </span>
                        @elseif ($column === 'rol')
                            <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-medium text-blue-700">{{ $value }}</span>
                        @else
                            {{ $value }}
                        @endif
                    </td>
                @endforeach
                <td class="px-4 py-2 text-right">
                    <div class="flex justify-end gap-1">
                        <button type="button" wire:click="editarUsuario({{ $usuario->id }})" class="icon-button text-accent-ink"
                            title="Editar usuario" aria-label="Editar usuario {{ $usuario->name }}"><x-icon name="edit" /></button>
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="{{ count($visibleColumns) + 1 }}" class="px-6 py-12 text-center text-muted">No se encontraron usuarios registrados.</td></tr>
        @endforelse

        <x-slot:pagination>
            <x-table-pagination :paginator="$usuarios" label="Paginación de usuarios" />
        </x-slot:pagination>
    </x-data-table>

    @if ($mostrarModal)
        @include('livewire.administracion.usuarios.modal')
    @endif
</div>
