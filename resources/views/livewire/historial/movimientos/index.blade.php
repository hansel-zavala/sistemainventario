<div>
    <x-page-header class="mb-6" section="Seguimiento y control" icon="history"
        title="Historial de movimientos" description="Consulta centralizada de los movimientos realizados en el Departamento de Informática." />

    @php
        /** @var string $filtroTipo */
        /** @var string $filtroArticuloTipo */
        /** @var string $filtroResponsable */
        /** @var string $orden */

        $columns = \App\Services\Movimientos\HistorialMovimientosTable::COLUMNS;
        $orders = \App\Services\Movimientos\MovimientosTable::ORDERS;
        $selects = [
            'filtroTipo' => ['Movimiento', \App\Services\Movimientos\HistorialMovimientosTable::TYPES],
            'filtroArticuloTipo' => ['Tipo de artículo', \App\Services\Movimientos\HistorialMovimientosTable::ITEMS],
            'filtroResponsable' => ['Responsable', $usuarios],
            'orden' => ['Orden por fecha', $orders],
        ];
        $activeFilters = array_filter([
            'filtroTipo' => isset($selects['filtroTipo'][1][$filtroTipo]) ? 'Movimiento: '.$selects['filtroTipo'][1][$filtroTipo] : null,
            'filtroArticuloTipo' => isset($selects['filtroArticuloTipo'][1][$filtroArticuloTipo]) ? 'Tipo de artículo: '.$selects['filtroArticuloTipo'][1][$filtroArticuloTipo] : null,
            'filtroResponsable' => isset($usuarios[$filtroResponsable]) ? 'Responsable: '.$usuarios[$filtroResponsable] : null,
            'orden' => $orden !== \App\Services\Movimientos\MovimientosTable::DEFAULT_ORDER && isset($orders[$orden]) ? 'Orden: '.$orders[$orden] : null,
            'desde' => $desde !== '' ? 'Desde: '.$desde : null,
            'hasta' => $hasta !== '' ? 'Hasta: '.$hasta : null,
        ]);
        $indicadores = [
            'apertura' => ['titulo' => 'Apertura de inventario', 'icono' => 'inventory', 'fondo' => 'bg-blue-100', 'texto' => 'text-blue-800'],
            'entrada' => ['titulo' => 'Entrada de inventario', 'icono' => 'box-in', 'fondo' => 'bg-emerald-100', 'texto' => 'text-emerald-800'],
            'salida' => ['titulo' => 'Salida de inventario', 'icono' => 'box-out', 'fondo' => 'bg-red-100', 'texto' => 'text-red-800'],
            'prestamo' => ['titulo' => 'Préstamo de artículo', 'icono' => 'loan', 'fondo' => 'bg-purple-100', 'texto' => 'text-purple-800'],
            'devolucion' => ['titulo' => 'Devolución de artículo', 'icono' => 'return', 'fondo' => 'bg-teal-100', 'texto' => 'text-teal-800'],
            'recarga' => ['titulo' => 'Recarga de tinta', 'icono' => 'refill', 'fondo' => 'bg-indigo-100', 'texto' => 'text-indigo-800'],
            'creacion_ingreso' => ['titulo' => 'Creación de ingreso', 'icono' => 'entry', 'fondo' => 'bg-accent-soft', 'texto' => 'text-accent-ink'],
            'edicion_ingreso' => ['titulo' => 'Edición de ingreso', 'icono' => 'edit', 'fondo' => 'bg-accent-soft', 'texto' => 'text-accent-ink'],
            'creacion_servicio' => ['titulo' => 'Creación de servicio', 'icono' => 'audit', 'fondo' => 'bg-accent-soft', 'texto' => 'text-accent-ink'],
            'edicion_servicio' => ['titulo' => 'Edición de servicio', 'icono' => 'edit', 'fondo' => 'bg-accent-soft', 'texto' => 'text-accent-ink'],
            'creacion_diagnostico' => ['titulo' => 'Creación de diagnóstico', 'icono' => 'search', 'fondo' => 'bg-accent-soft', 'texto' => 'text-accent-ink'],
            'edicion_diagnostico' => ['titulo' => 'Edición de diagnóstico', 'icono' => 'edit', 'fondo' => 'bg-accent-soft', 'texto' => 'text-accent-ink'],
            'creacion_pase_salida' => ['titulo' => 'Creación de pase de salida', 'icono' => 'exit', 'fondo' => 'bg-accent-soft', 'texto' => 'text-accent-ink'],
            'edicion_pase_salida' => ['titulo' => 'Edición de pase de salida', 'icono' => 'edit', 'fondo' => 'bg-accent-soft', 'texto' => 'text-accent-ink'],
        ];
        $indicadorGenerico = ['titulo' => 'Movimiento de inventario', 'icono' => 'movements', 'fondo' => 'bg-neutral-state', 'texto' => 'text-neutral-state-ink'];
    @endphp

    @if ($movimientoSeleccionado && ! $detalleMovimiento)
        <p role="status" class="mb-4 rounded-lg border border-line bg-surface p-3 text-sm text-muted">Este movimiento ya no está disponible.</p>
    @endif

    <x-tablas.data-table id="historial-movimientos" label="Registro de movimientos" :columns="$columns"
        :show-columns="false" :sortable="false" actions-label="Acción"
        :collapsible-filters="true" :active-filter-count="count($activeFilters)"
        :export-disabled="$filterErrors->isNotEmpty()" search-label="Buscar movimientos"
        search-placeholder="Artículo, código, inventario, detalle o responsable...">
        <x-slot:filters>
            @foreach ($selects as $field => [$label, $options])
                <x-searchable-select wire:key="historial-select-{{ $field }}" id="historial-movimientos-filter-{{ $field }}"
                    :label="$label" :options="$options" :model="$field" :all-label="$field === 'orden' ? null : 'Todos'"
                    :error-id="$filterErrors->has($field) ? 'historial-filter-error' : null" />
            @endforeach
            @foreach (['desde' => 'Desde', 'hasta' => 'Hasta'] as $field => $label)
                <label wire:key="historial-date-{{ $field }}" class="text-sm font-medium text-muted">{{ $label }}
                    <input type="date" wire:model.live="{{ $field }}" @if ($filterErrors->has($field)) aria-invalid="true" aria-describedby="historial-filter-error" @endif
                        class="mt-1 min-h-11 w-full rounded-lg border border-line bg-surface px-3 text-sm text-ink">
                </label>
            @endforeach
        </x-slot:filters>
        @if (auth()->user()->can('historial.movimientos.exportar'))
            <x-slot:export>
                <x-tablas.table-export id="historial-movimientos" :action="route('historial.movimientos.exportar')" :buscar="$buscar"
                    :visible-columns="array_keys(\App\Services\Movimientos\HistorialMovimientosTable::EXPORT_COLUMNS)" :export-filters="$filters" :show-date-fields="false" />
            </x-slot:export>
        @endif
        <x-slot:summary>
            @if ($filterErrors->isNotEmpty())
                <span id="historial-filter-error" class="text-red-700">{{ $filterErrors->first() }}</span>
            @else
                Mostrando {{ $eventosHistorial->count() }} de {{ $eventosHistorial->total() }} movimientos encontrados
            @endif
        </x-slot:summary>
        <x-slot:filterChips>
            @foreach ($activeFilters as $filter => $label)
                <button type="button" wire:key="historial-chip-{{ $filter }}" wire:click="removeFilter('{{ $filter }}')"
                    wire:loading.attr="disabled" aria-label="Quitar filtro {{ $label }}"
                    class="inline-flex min-h-8 max-w-full cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-canvas px-2.5 py-1 text-left text-sm text-ink hover:bg-accent-soft disabled:opacity-50">
                    <span class="min-w-0 wrap-break-word">{{ $label }}</span>
                    <x-icon name="close" class="size-3.5" />
                </button>
            @endforeach
        </x-slot:filterChips>

        @forelse ($eventosHistorial as $evento)
            @php($indicador = $indicadores[$evento->tipo] ?? $indicadorGenerico)
            @php($esTaller = \App\Services\Movimientos\HistorialMovimientosTable::esFuenteTaller($evento->fuente))
            <tr wire:key="historial-{{ $evento->fuente }}-{{ $evento->origen_id }}" class="hover:bg-table-hover">
                <td class="whitespace-nowrap px-5 py-4 text-muted">{{ \Illuminate\Support\Carbon::parse($evento->fecha)->format('d/m/Y H:i') }}</td>
                <td class="px-5 py-4">
                    <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $indicador['fondo'] }} {{ $indicador['texto'] }}">
                        {{ \App\Services\Movimientos\HistorialMovimientosTable::TYPES[$evento->tipo] ?? $evento->tipo }}
                    </span>
                </td>
                <td class="px-5 py-4">
                    <div class="font-medium text-ink">{{ $evento->articulo }}</div>
                    <div class="mt-1 text-xs text-muted">{{ \App\Services\Movimientos\HistorialMovimientosTable::ITEMS[$evento->tipo_item] ?? 'Artículo' }}</div>
                </td>
                <td class="px-5 py-4">
                    @if ($esTaller)
                        <span class="text-muted" aria-label="No aplica">—</span>
                    @else
                        <div class="font-semibold text-ink">{{ number_format((float) $evento->cantidad, 2, '.', '') }}</div>
                        <div class="text-xs text-muted">{{ $evento->unidad }}</div>
                    @endif
                </td>
                <td class="px-5 py-4 text-muted">{{ $evento->responsable ?? 'Usuario no disponible' }}</td>
                <td class="min-w-64 px-5 py-4">
                    @if ($evento->anterior !== null && $evento->posterior !== null)
                        <div class="text-xs text-muted">Existencia anterior: {{ number_format((float) $evento->anterior, 2, '.', '') }}</div>
                        <div class="mt-1 text-xs text-muted">Existencia posterior: {{ number_format((float) $evento->posterior, 2, '.', '') }}</div>
                    @elseif (! $esTaller)
                        <div class="text-xs text-muted">Sin saldo de inventario registrado en esta operación.</div>
                    @endif
                    @if ($evento->detalle !== '')
                        <div class="mt-2 text-xs text-muted">{{ $evento->detalle }}</div>
                    @endif
                </td>
                <td class="px-5 py-4 text-right">
                    @if (auth()->user()->can('historial.movimientos.detalle'))
                        <button type="button" id="movimiento-{{ $evento->fuente }}-{{ $evento->origen_id }}"
                            wire:click="verDetalle('{{ $evento->fuente }}', {{ $evento->origen_id }})" aria-haspopup="dialog"
                            wire:loading.attr="disabled" wire:target="verDetalle, cerrarDetalle"
                            aria-label="Ver detalle de {{ $evento->articulo }}"
                            class="whitespace-nowrap rounded-lg border border-field-border px-3 py-1.5 text-sm font-medium text-ink hover:bg-canvas disabled:opacity-50">
                            Ver detalle
                        </button>
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ count($columns) + 1 }}" class="px-6 py-12 text-center text-muted">
                    {{ $filterErrors->isNotEmpty() ? 'Corrija los filtros para ver los movimientos.' : 'No se encontraron movimientos con los filtros seleccionados.' }}
                </td>
            </tr>
        @endforelse

        <x-slot:pagination>
            <x-tablas.table-pagination :paginator="$eventosHistorial" label="Paginación del historial de movimientos" />
        </x-slot:pagination>
    </x-tablas.data-table>

    @if ($detalleMovimiento)
        @include('livewire.historial.movimientos.modal', [
            'movimiento' => $detalleMovimiento,
            'indicador' => $indicadores[$detalleMovimiento->tipo] ?? $indicadorGenerico,
        ])
    @endif
</div>
