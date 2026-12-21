<div class="space-y-6">
    <x-page-header section="Seguimiento y control" icon="audit"
        title="Auditoría del sistema" description="Consulte las operaciones administrativas, accesos y eventos de seguridad del sistema.">
        <x-slot:actions>
            <span class="inline-flex w-fit items-center rounded-full bg-neutral-state px-4 py-2 text-sm font-medium text-neutral-state-ink">
                Registro de solo lectura
            </span>
        </x-slot:actions>
    </x-page-header>

    @php
        /** @var string $filtroModulo */
        /** @var string $filtroAccion */
        /** @var string $filtroUsuario */
        /** @var string $orden */

        $columns = \App\Services\Administracion\Auditorias\AuditoriasTable::COLUMNS;
        $orders = \App\Services\Movimientos\MovimientosTable::ORDERS;
        $coloresAccion = static fn (string $accion): array => match ($accion) {
            'creacion', 'inicio_sesion_exitoso', 'contrasena_restablecida' => ['bg-emerald-100', 'text-emerald-800'],
            'actualizacion', 'cambio_rol', 'cambio_contrasena', 'permisos_rol', 'cambio_permisos_individuales' => ['bg-orange-100', 'text-orange-800'],
            'asignacion_individual' => ['bg-emerald-100', 'text-emerald-800'],
            'retiro_individual', 'restablecimiento_individual' => ['bg-red-100', 'text-red-800'],
            'eliminacion', 'inicio_sesion_fallido', 'bloqueo_login' => ['bg-red-100', 'text-red-800'],
            'activacion', 'recuperacion_solicitada', 'codigo_recuperacion_verificado' => ['bg-blue-100', 'text-blue-800'],
            default => ['bg-neutral-state', 'text-neutral-state-ink'],
        };
        $selects = [
            'filtroModulo' => ['Módulo', \App\Services\Administracion\Auditorias\AuditoriasTable::MODULOS],
            'filtroAccion' => ['Acción', \App\Services\Administracion\Auditorias\AuditoriasTable::ACCIONES],
            'filtroUsuario' => ['Responsable', $usuarios],
            'orden' => ['Orden por fecha', $orders],
        ];
        $activeFilters = array_filter([
            'filtroModulo' => isset($selects['filtroModulo'][1][$filtroModulo]) ? 'Módulo: '.$selects['filtroModulo'][1][$filtroModulo] : null,
            'filtroAccion' => isset($selects['filtroAccion'][1][$filtroAccion]) ? 'Acción: '.$selects['filtroAccion'][1][$filtroAccion] : null,
            'filtroUsuario' => isset($usuarios[$filtroUsuario]) ? 'Responsable: '.$usuarios[$filtroUsuario] : null,
            'orden' => $orden !== \App\Services\Movimientos\MovimientosTable::DEFAULT_ORDER && isset($orders[$orden]) ? 'Orden: '.$orders[$orden] : null,
            'desde' => $desde !== '' ? 'Desde: '.$desde : null,
            'hasta' => $hasta !== '' ? 'Hasta: '.$hasta : null,
        ]);
    @endphp

    <x-tablas.data-table id="auditorias" label="Historial de auditoría" :columns="$columns"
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
        @if (auth()->user()->can('auditoria.exportar'))
            <x-slot:export>
                <x-tablas.table-export id="auditorias" :action="route('administracion.auditorias.exportar')" :buscar="$buscar"
                    :visible-columns="array_keys(\App\Services\Administracion\Auditorias\AuditoriasTable::COLUMNS)" :export-filters="$filters" :show-date-fields="false" />
            </x-slot:export>
        @endif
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
                        <tr wire:key="auditoria-{{ $auditoria->id }}" class="hover:bg-table-hover">
                            @php
                                $values = \App\Services\Administracion\Auditorias\AuditoriasTable::values($auditoria);
                                [$fondoAccion, $colorAccion] = $coloresAccion($auditoria->accion);
                            @endphp
                            <td class="whitespace-nowrap px-5 py-4 text-muted">{{ $values['fecha'] }}</td>
                            <td class="px-5 py-4 text-muted">{{ $values['responsable'] }}</td>
                            <td class="px-5 py-4 font-medium text-ink">{{ $values['modulo'] }}</td>
                            <td class="px-5 py-4 text-muted">{{ $values['registro'] }}</td>

                            <td class="px-5 py-4">
                                <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $fondoAccion }} {{ $colorAccion }}">
                                    {{ $values['accion'] }}
                                </span>
                            </td>
                            <td class="px-5 py-4 text-right">
                                @if (auth()->user()->can('auditoria.detalle'))
                                    <button type="button" wire:click="verDetalle({{ $auditoria->id }})"
                                            class="whitespace-nowrap rounded-lg border border-field-border px-3 py-1.5 text-sm font-medium text-ink hover:bg-canvas">
                                        Ver detalle
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-muted">
                                {{ $filterErrors->isNotEmpty() ? 'Corrija los filtros para ver la auditoría.' : 'No se encontraron registros de auditoría con los filtros seleccionados.' }}
                            </td>
                        </tr>
                    @endforelse
        <x-slot:pagination>
            <x-tablas.table-pagination :paginator="$auditorias" label="Paginación de auditoría" />
        </x-slot:pagination>
    </x-tablas.data-table>
    @if ($mostrarDetalle && $auditoriaSeleccionada)
        @include('livewire.administracion.auditorias.modal', ['coloresActividad' => $coloresAccion($auditoriaSeleccionada->accion)])
    @endif
</div>
