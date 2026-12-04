<div class="space-y-6">
    {{-- Encabezado --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Auditoría del sistema</h1>
            <p class="mt-1 text-sm text-gray-500">
                Consulte las operaciones administrativas, accesos y eventos de seguridad del sistema.
            </p>
        </div>
        <span class="inline-flex w-fit items-center rounded-lg bg-gray-100 px-4 py-2 text-sm font-medium text-gray-600">
            Registro de solo lectura
        </span>
    </div>

    @php
        /** @var string $filtroModulo */
        /** @var string $filtroAccion */
        /** @var string $filtroUsuario */
        /** @var string $orden */

        $columns = \App\Services\AuditoriasTable::COLUMNS;
        $orders = \App\Services\MovimientosTable::ORDERS;
        $selects = [
            'filtroModulo' => ['Módulo', \App\Services\AuditoriasTable::MODULOS],
            'filtroAccion' => ['Acción', \App\Services\AuditoriasTable::ACCIONES],
            'filtroUsuario' => ['Responsable', $usuarios],
            'orden' => ['Orden por fecha', $orders],
        ];
        $activeFilters = array_filter([
            'filtroModulo' => isset($selects['filtroModulo'][1][$filtroModulo]) ? 'Módulo: '.$selects['filtroModulo'][1][$filtroModulo] : null,
            'filtroAccion' => isset($selects['filtroAccion'][1][$filtroAccion]) ? 'Acción: '.$selects['filtroAccion'][1][$filtroAccion] : null,
            'filtroUsuario' => isset($usuarios[$filtroUsuario]) ? 'Responsable: '.$usuarios[$filtroUsuario] : null,
            'orden' => $orden !== \App\Services\MovimientosTable::DEFAULT_ORDER && isset($orders[$orden]) ? 'Orden: '.$orders[$orden] : null,
            'desde' => $desde !== '' ? 'Desde: '.$desde : null,
            'hasta' => $hasta !== '' ? 'Hasta: '.$hasta : null,
        ]);
    @endphp

    <x-data-table id="auditorias" label="Historial de auditoría" :columns="$columns"
        :show-columns="false" :sortable="false" actions-label="Detalle"
        :collapsible-filters="true" :active-filter-count="count($activeFilters)"
        :export-disabled="$filterErrors->isNotEmpty()" search-label="Buscar en la auditoría"
        search-placeholder="Usuario, módulo, acción o IP...">
        <x-slot:filters>
            @foreach ($selects as $field => [$label, $options])
                <x-searchable-select wire:key="auditoria-select-{{ $field }}" id="auditorias-filter-{{ $field }}"
                    :label="$label" :options="$options" :model="$field" :all-label="$field === 'orden' ? null : 'Todos'"
                    :error-id="$filterErrors->has($field) ? 'auditoria-filter-error' : null" />
            @endforeach
            @foreach (['desde' => 'Desde', 'hasta' => 'Hasta'] as $field => $label)
                <label wire:key="auditoria-date-{{ $field }}" class="text-sm font-medium text-muted">{{ $label }}
                    <input type="date" wire:model.live="{{ $field }}" @if ($filterErrors->has($field)) aria-invalid="true" aria-describedby="auditoria-filter-error" @endif
                        class="mt-1 min-h-11 w-full rounded-lg border border-line bg-surface px-3 text-sm text-ink">
                </label>
            @endforeach
        </x-slot:filters>
        <x-slot:export>
            <x-table-export id="auditorias" :action="route('administracion.auditorias.exportar')" :buscar="$buscar"
                :visible-columns="array_keys(\App\Services\AuditoriasTable::COLUMNS)" :export-filters="$filters" :show-date-fields="false" />
        </x-slot:export>
        <x-slot:summary>
            @if ($filterErrors->isNotEmpty())
                <span id="auditoria-filter-error" class="text-red-700">{{ $filterErrors->first() }}</span>
            @else
                Mostrando {{ $auditorias->count() }} de {{ $auditorias->total() }} registros encontrados
            @endif
        </x-slot:summary>
        <x-slot:filterChips>
            @foreach ($activeFilters as $filter => $label)
                <button type="button" wire:key="auditoria-chip-{{ $filter }}" wire:click="removeFilter('{{ $filter }}')"
                    wire:loading.attr="disabled" aria-label="Quitar filtro {{ $label }}"
                    class="inline-flex min-h-8 max-w-full cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-canvas px-2.5 py-1 text-left text-sm text-ink hover:bg-accent-soft disabled:opacity-50">
                    <span class="min-w-0 wrap-break-word">{{ $label }}</span>
                    <x-icon name="close" class="size-3.5" />
                </button>
            @endforeach
        </x-slot:filterChips>

                    @forelse ($auditorias as $auditoria)
                        <tr wire:key="auditoria-{{ $auditoria->id }}" class="hover:bg-gray-50">
                            @php
                                $values = \App\Services\AuditoriasTable::values($auditoria);
                            @endphp
                            <td class="whitespace-nowrap px-5 py-4 text-gray-600">{{ $values['fecha'] }}</td>
                            <td class="px-5 py-4 text-gray-600">{{ $values['responsable'] }}</td>
                            <td class="px-5 py-4 font-medium text-gray-800">{{ $values['modulo'] }}</td>
                            <td class="px-5 py-4 text-gray-600">{{ $values['registro'] }}</td>

                            <td class="px-5 py-4">
                                @php
                                    $colorAccion = match ($auditoria->accion) {
                                        'creacion', 'activacion' => 'bg-green-100 text-green-800',
                                        'desactivacion' => 'bg-red-100 text-red-800',
                                        'cambio_rol', 'cambio_contrasena', 'contrasena_restablecida' => 'bg-purple-100 text-purple-800',
                                        'inicio_sesion_fallido', 'bloqueo_login', 'sesion_vencida' => 'bg-red-100 text-red-800',
                                        'inicio_sesion_exitoso', 'cierre_sesion' => 'bg-cyan-100 text-cyan-800',
                                        'recuperacion_solicitada', 'codigo_recuperacion_verificado' => 'bg-amber-100 text-amber-800',
                                        default => 'bg-blue-100 text-blue-800',
                                    };
                                @endphp
                                <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $colorAccion }}">
                                    {{ $values['accion'] }}
                                </span>
                            </td>
                            <td class="px-5 py-4 text-right">
                                <button type="button" wire:click="verDetalle({{ $auditoria->id }})"
                                        class="whitespace-nowrap rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">
                                    Ver detalle
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-gray-500">
                                {{ $filterErrors->isNotEmpty() ? 'Corrija los filtros para ver la auditoría.' : 'No se encontraron registros de auditoría con los filtros seleccionados.' }}
                            </td>
                        </tr>
                    @endforelse
        <x-slot:pagination>
            <x-table-pagination :paginator="$auditorias" label="Paginación de auditoría" />
        </x-slot:pagination>
    </x-data-table>
    @if ($mostrarDetalle && $auditoriaSeleccionada)
        @include('livewire.administracion.auditorias.modal')
    @endif
</div>
