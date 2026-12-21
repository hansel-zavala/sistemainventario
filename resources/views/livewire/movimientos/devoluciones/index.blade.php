
<div>
    <x-page-header class="mb-6" section="Movimientos de inventario" icon="return"
        title="Devoluciones de activos" description="Controle devoluciones parciales y completas." />

    @php
        /** @var string $filtroEstado */
        /** @var string $orden */
        /** @var string $tipoArticulo */
        /** @var string $destino */
        /** @var string $tipoFecha */

        $types = \App\Services\Movimientos\Prestamos\PrestamosTable::TYPES;
        $columns = \App\Services\Movimientos\Devoluciones\DevolucionesTable::COLUMNS;
        $orders = \App\Services\Movimientos\MovimientosTable::ORDERS;

        $states = \App\Services\Movimientos\Devoluciones\DevolucionesTable::STATES;
        $dateTypes = \App\Services\Movimientos\Devoluciones\DevolucionesTable::DATE_TYPES;
        $activeFilters = array_filter([
            'tipoFecha' => $tipoFecha !== \App\Services\Movimientos\Devoluciones\DevolucionesTable::DEFAULT_DATE && isset($dateTypes[$tipoFecha]) ? $dateTypes[$tipoFecha] : null,
            'filtroEstado' => $filtroEstado !== \App\Services\Movimientos\Devoluciones\DevolucionesTable::DEFAULT_STATE && isset($states[$filtroEstado]) ? 'Estado: '.$states[$filtroEstado] : null,
            'orden' => $orden !== \App\Services\Movimientos\MovimientosTable::DEFAULT_ORDER && isset($orders[$orden]) ? 'Orden: '.$orders[$orden] : null,
            'tipoArticulo' => isset($types[$tipoArticulo]) ? 'Tipo de activo: '.$types[$tipoArticulo] : null,
            'desde' => $desde !== '' ? 'Desde: '.$desde : null,
            'hasta' => $hasta !== '' ? 'Hasta: '.$hasta : null,
            'destino' => isset($destinationOptions[$destino]) ? 'Departamento destino: '.$destinationOptions[$destino] : null,
        ]);
    @endphp

    <x-tablas.data-table id="devoluciones" label="Listado de devoluciones" :columns="$columns"
        :show-columns="false" :sortable="false" :show-actions="false"
        :collapsible-filters="true" :active-filter-count="count($activeFilters)"
        :export-disabled="$filterErrors->isNotEmpty()" search-label="Buscar devoluciones"
        search-placeholder="Activo, código, responsable o departamento...">
        <x-slot:filters>
            <x-searchable-select id="devoluciones-filter-filtroEstado" label="Estado"
                :options="$states" model="filtroEstado"
                :error-id="$filterErrors->has('filtroEstado') ? 'devoluciones-filter-error' : null" />
            <x-searchable-select id="devoluciones-filter-tipoArticulo" label="Tipo de activo"
                :options="$types" model="tipoArticulo" all-label="Todos"
                :error-id="$filterErrors->has('tipoArticulo') ? 'devoluciones-filter-error' : null" />
            <x-searchable-select id="devoluciones-filter-destino" label="Departamento destino"
                :options="$destinationOptions" model="destino" all-label="Todos"
                :error-id="$filterErrors->has('destino') ? 'devoluciones-filter-error' : null" />
            <x-searchable-select id="devoluciones-filter-tipoFecha" label="Fecha de referencia"
                :options="$dateTypes" model="tipoFecha"
                :error-id="$filterErrors->has('tipoFecha') ? 'devoluciones-filter-error' : null" />
            <x-searchable-select id="devoluciones-filter-orden" label="Orden por fecha"
                :options="$orders" model="orden" class="sm:col-span-2"
                :error-id="$filterErrors->has('orden') ? 'devoluciones-filter-error' : null" />
            @foreach (['desde' => 'Desde', 'hasta' => 'Hasta'] as $field => $label)
                <label wire:key="devoluciones-filter-{{ $field }}" class="text-sm font-medium text-muted">{{ $label }}
                    <input type="date" wire:model.live="{{ $field }}" @if ($filterErrors->has($field)) aria-invalid="true" aria-describedby="devoluciones-filter-error" @endif
                        class="mt-1 min-h-11 w-full rounded-lg border border-line bg-surface px-3 text-sm text-ink">
                </label>
            @endforeach
        </x-slot:filters>
        @if (auth()->user()->can('movimientos.devoluciones.exportar'))
            <x-slot:export>
                <x-tablas.table-export id="devoluciones" :action="route('movimientos.devoluciones.exportar')" :buscar="$buscar"
                    :visible-columns="array_keys($columns)" :export-filters="$filters" :show-date-fields="false" />
            </x-slot:export>
        @endif
        <x-slot:summary>
            @if ($filterErrors->isNotEmpty())
                <span id="devoluciones-filter-error" class="text-red-700">{{ $filterErrors->first() }}</span>
            @else
                Mostrando {{ $prestamos->count() }} de {{ $prestamos->total() }} préstamos encontrados
                @if ($filtroEstado === \App\Services\Movimientos\Devoluciones\DevolucionesTable::DEFAULT_STATE)
                    · Pendientes
                @endif
            @endif
        </x-slot:summary>
        <x-slot:filterChips>
            @foreach ($activeFilters as $filter => $label)
                <button type="button" wire:key="devoluciones-filter-chip-{{ $filter }}" wire:click="removeFilter('{{ $filter }}')"
                    wire:loading.attr="disabled" aria-label="Quitar filtro {{ $label }}"
                    class="inline-flex min-h-8 max-w-full cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-canvas px-2.5 py-1 text-left text-sm text-ink hover:bg-accent-soft disabled:opacity-50">
                    <span class="min-w-0 wrap-break-word">{{ $label }}</span>
                    <x-icon name="close" class="size-3.5" />
                </button>
            @endforeach
        </x-slot:filterChips>
        <x-slot:content>
            <div class="space-y-3 p-3 sm:p-4">
                @forelse ($prestamos as $prestamo)
                    @include('livewire.movimientos.devoluciones.tarjeta-historial', ['prestamo' => $prestamo])
                @empty
                    <p class="rounded-xl border border-line bg-canvas px-4 py-10 text-center text-sm text-muted">
                        {{ $filterErrors->isNotEmpty() ? 'Corrija los filtros para ver los préstamos.' : 'No se encontraron préstamos.' }}
                    </p>
                @endforelse
            </div>
        </x-slot:content>
        <x-slot:pagination>
            <x-tablas.table-pagination :paginator="$prestamos" label="Paginación de devoluciones" />
        </x-slot:pagination>
    </x-tablas.data-table>

    {{-- Modal de devolución --}}
    @if ($mostrarModal && $prestamoSeleccionado)
        <div x-data="movementForm(() => [$wire.seleccionados, $wire.cantidades, $wire.observacionesDetalle])"
            class="fixed inset-0 z-50 overflow-y-auto bg-overlay px-4 py-8">
            <div class="mx-auto w-full max-w-4xl rounded-xl bg-surface p-6 shadow-xl">
                <div class="mb-5 flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-xl font-bold text-ink">
                            Registrar devolución
                        </h2>
                        <p class="mt-1 text-sm text-muted">
                            Préstamo #{{ $prestamoSeleccionado->id }}
                            — {{ $prestamoSeleccionado->persona_recibe }}
                        </p>
                    </div>

                    <button
                        type="button"
                        x-on:click="closeForm()" wire:loading.attr="disabled" wire:target="guardarDevolucion"
                        aria-label="Cerrar devolución" class="text-2xl text-muted hover:text-muted"
                    >
                        ×
                    </button>
                </div>

                <form x-on:submit.prevent="$dispatch('confirm-action', { type: 'returnItems', run: () => $wire.guardarDevolucion() })" class="space-y-5">
                    <div class="rounded-lg bg-blue-50 p-4 text-sm text-blue-800">
                        Marque los activos que está recibiendo. En herramientas
                        por cantidad puede indicar cuántas unidades regresaron.
                    </div>

                    @error('seleccionados')
                        <p class="text-sm text-red-600">{{ $message }}</p>
                    @enderror

                    @foreach ($prestamoSeleccionado->detalles as $detalle)
                        @php
                            $esPorCantidad = $detalle->herramienta_id !== null
                                && $detalle->herramienta?->tipo_control === 'cantidad';

                            $nombreActivo = $detalle->equipo_id !== null
                                ? trim(
                                    ($detalle->equipo?->tipoEquipo?->nombre ?? 'Equipo')
                                    . ' '
                                    . ($detalle->equipo?->marca?->nombre ?? '')
                                    . ' '
                                    . ($detalle->equipo?->modelo ?? '')
                                )
                                : ($detalle->herramienta?->nombre ?? 'Herramienta');

                            $permiteDecimales = $esPorCantidad
                                && (bool) $detalle->herramienta?->unidadMedida?->permite_decimales;
                        @endphp

                        <div
                            wire:key="detalle-devolucion-{{ $detalle->id }}"
                            class="rounded-xl border border-line p-4"
                        >
                            <label class="flex items-start gap-3">
                                <input
                                    type="checkbox"
                                    wire:model.live="seleccionados.{{ $detalle->id }}"
                                    class="mt-1 rounded border-field-border"
                                >

                                <span class="flex-1">
                                    <span class="block font-semibold text-ink">
                                        {{ $nombreActivo }}
                                    </span>

                                    <span class="mt-1 block text-sm text-muted">
                                        Pendiente de devolución:
                                        {{ number_format($detalle->cantidad_pendiente, 2) }}
                                    </span>
                                </span>
                            </label>

                            @if ($seleccionados[$detalle->id] ?? false)
                                <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
                                    <div>
                                        <label class="mb-1 block text-sm font-medium text-ink">
                                            Cantidad que devuelve *
                                        </label>

                                        @if ($esPorCantidad)
                                            <input
                                                type="number"
                                                min="{{ $permiteDecimales ? '0.01' : '1' }}"
                                                max="{{ $detalle->cantidad_pendiente }}"
                                                step="{{ $permiteDecimales ? '0.01' : '1' }}"
                                                wire:model="cantidades.{{ $detalle->id }}"
                                                class="w-full rounded-lg border border-field-border px-4 py-2"
                                            >
                                        @else
                                            <input
                                                type="number"
                                                value="1"
                                                readonly
                                                class="w-full rounded-lg border border-line bg-canvas px-4 py-2"
                                            >
                                        @endif

                                        @error("cantidades.$detalle->id")
                                            <p class="mt-1 text-sm text-red-600">
                                                {{ $message }}
                                            </p>
                                        @enderror
                                    </div>

                                    <div>
                                        <label class="mb-1 block text-sm font-medium text-ink">
                                            Observaciones
                                        </label>

                                        <textarea
                                            wire:model="observacionesDetalle.{{ $detalle->id }}"
                                            rows="2"
                                            placeholder="Estado en que se recibe..."
                                            class="w-full rounded-lg border border-field-border px-4 py-2"
                                        ></textarea>

                                        @error("observacionesDetalle.$detalle->id")
                                            <p class="mt-1 text-sm text-red-600">
                                                {{ $message }}
                                            </p>
                                        @enderror
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endforeach

                    <div class="flex justify-end gap-3 border-t border-line pt-5">
                        <button
                            type="button"
                            x-on:click="closeForm()" wire:loading.attr="disabled" wire:target="guardarDevolucion"
                            class="rounded-lg border border-field-border px-4 py-2 text-ink hover:bg-canvas"
                        >
                            Cancelar
                        </button>

                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="guardarDevolucion"
                            class="rounded-lg bg-accent px-4 py-2 font-medium text-on-accent hover:bg-accent-hover disabled:opacity-60"
                        >
                            <span wire:loading.remove wire:target="guardarDevolucion">Confirmar devolución</span>
                            <span wire:loading wire:target="guardarDevolucion">Registrando…</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
