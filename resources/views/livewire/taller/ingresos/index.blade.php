<div class="space-y-6" x-data
    x-on:taller-ingreso-modal-cerrado.window="$nextTick(() => (document.getElementById('ver-ingreso-' + $event.detail.ingresoId) ?? $refs.nuevoIngreso).focus())">
    <header class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-ink">Ingresos de Taller</h1>
            <p class="mt-1 text-sm text-muted">Recepción de equipos para revisión, mantenimiento y otros servicios técnicos.</p>
        </div>
        <button type="button" x-ref="nuevoIngreso" wire:click="abrirNuevoIngreso" wire:loading.attr="disabled" wire:target="abrirNuevoIngreso"
            aria-haspopup="dialog" class="primary-button rounded-full">
            <x-icon name="plus" class="size-4" /> Nuevo ingreso
        </button>
    </header>

    @if ($borradorGuardadoId !== null)
        <div role="status" class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            Se guardó el borrador.
            <a href="{{ route('taller.ingresos.ver', $borradorGuardadoId) }}" class="font-semibold underline">Abrir borrador</a>
        </div>
    @endif

    @php
        $columns = \App\Services\IngresosTallerTable::COLUMNS;
        $columnSelects = [
            'tipo_equipo' => ['tipoEquipo', $typeOptions],
            'departamento_nombre' => ['departamentoId', $departmentOptions],
            'estado' => ['filtroEstado', \App\Models\IngresoTaller::ESTADOS_INGRESO],
        ];
        $activeFilters = [];
        foreach ($columnSelects as $column => [$field, $options]) {
            if (isset($options[$filters[$field]])) {
                $activeFilters[$field] = $columns[$column].': '.$options[$filters[$field]];
            }
        }
        foreach (['desde' => 'Desde', 'hasta' => 'Hasta'] as $field => $label) {
            if ($filters[$field] !== '') {
                $activeFilters[$field] = $label.': '.$filters[$field];
            }
        }
    @endphp

    <x-data-table id="ingresos-taller" label="Ingresos registrados" :columns="$columns"
        :visible-columns="$visibleColumns" :sort-column="$sortColumn" :sort-direction="$sortDirection"
        :collapsible-filters="true" :active-filter-count="count($activeFilters)" :export-disabled="$filterErrors->isNotEmpty()"
        search-label="Buscar por folio o número de inventario" search-placeholder="Folio o número de inventario...">
        <x-slot:filters>
            @foreach ($columnSelects as $column => [$field, $options])
                <x-searchable-select wire:key="ingresos-taller-filter-{{ $field }}" id="ingresos-taller-filter-{{ $field }}"
                    :label="$columns[$column]" :options="$options" :model="$field" all-label="Todos"
                    :class="$column === 'estado' ? 'sm:col-span-2' : ''" />
            @endforeach
            <x-table-date-filters id="ingresos-taller" :errors="$filterErrors" date-label="fecha de ingreso" />
        </x-slot:filters>

        <x-slot:export>
            <x-table-export id="ingresos-taller" :action="route('taller.ingresos.exportar')" :buscar="$buscar"
                :visible-columns="$visibleColumns" :sort-column="$sortColumn" :sort-direction="$sortDirection"
                :export-filters="$filters" :show-date-fields="false" />
        </x-slot:export>

        <x-slot:summary>
            @if ($filterErrors->isNotEmpty())
                <span id="ingresos-taller-filter-error" class="text-red-700">{{ $filterErrors->first() }}</span>
            @else
                Mostrando {{ $ingresos->count() }} de {{ $ingresos->total() }} ingresos encontrados
            @endif
        </x-slot:summary>

        <x-slot:filterChips>
            @foreach ($activeFilters as $field => $label)
                <button type="button" wire:key="ingresos-taller-chip-{{ $field }}" wire:click="removeFilter('{{ $field }}')"
                    wire:loading.attr="disabled" aria-label="Quitar filtro {{ $label }}"
                    class="inline-flex min-h-8 max-w-full cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-canvas px-2.5 py-1 text-left text-sm text-ink hover:bg-accent-soft disabled:opacity-50">
                    <span class="min-w-0 wrap-break-word">{{ $label }}</span>
                    <x-icon name="close" class="size-3.5" />
                </button>
            @endforeach
        </x-slot:filterChips>

        @forelse ($ingresos as $ingreso)
            <tr wire:key="ingresos-taller-row-{{ $ingreso->id }}" class="hover:bg-canvas/60 focus-within:bg-canvas/60">
                @foreach ($visibleColumns as $column)
                    <td wire:key="ingresos-taller-cell-{{ $ingreso->id }}-{{ $column }}" class="px-4 py-3 text-sm text-ink">
                        @switch($column)
                            @case('folio')
                                <span class="whitespace-nowrap font-semibold">{{ $ingreso->folio ?? 'Por emitir' }}</span>
                                @break
                            @case('tipo_equipo')
                                <div class="font-medium">{{ $ingreso->tipo_equipo ?? 'Por identificar' }} {{ $ingreso->marca }}</div>
                                @if ($ingreso->numero_inventario)
                                    <div class="mt-0.5 text-xs text-muted">{{ $ingreso->numero_inventario }}</div>
                                @endif
                                @break
                            @case('departamento_nombre')
                                {{ $ingreso->departamento_nombre ?? 'Por indicar' }}
                                @break
                            @case('fecha_ingreso')
                                <span class="whitespace-nowrap text-muted">{{ $ingreso->fecha_ingreso?->format('d/m/Y H:i') ?? 'Pendiente' }}</span>
                                @break
                            @case('estado')
                                <span @class([
                                    'inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold',
                                    'bg-emerald-50 text-emerald-800' => $ingreso->firmado(),
                                    'bg-amber-50 text-amber-800' => $ingreso->emitido() && ! $ingreso->firmado(),
                                    'bg-canvas text-muted' => ! $ingreso->emitido() && ! $ingreso->firmado(),
                                ])>{{ $ingreso->estado() }}</span>
                                @break
                        @endswitch
                    </td>
                @endforeach
                <td class="px-4 py-3 text-right">
                    @if ($ingreso->emitido())
                        <button type="button" id="ver-ingreso-{{ $ingreso->id }}" wire:click="verIngreso({{ $ingreso->id }})"
                            wire:loading.attr="disabled" wire:target="verIngreso" aria-haspopup="dialog"
                            title="Ver ingreso" aria-label="Ver ingreso {{ $ingreso->folio }}"
                            class="icon-button disabled:cursor-not-allowed disabled:opacity-60">
                            <x-icon name="eye" />
                        </button>
                    @else
                        <a href="{{ route('taller.ingresos.ver', $ingreso) }}" class="whitespace-nowrap font-semibold text-accent hover:underline">
                            Continuar borrador<span class="sr-only"> {{ $ingreso->id }}</span>
                        </a>
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ count($visibleColumns) + 1 }}" class="px-4 py-10 text-center text-muted">
                    @if ($filterErrors->isNotEmpty())
                        Corrija los filtros para ver los ingresos.
                    @elseif ($activeFilters !== [] || filled(trim($buscar)))
                        No se encontraron ingresos con estos filtros.
                    @else
                        Todavía no hay ingresos de Taller.
                    @endif
                </td>
            </tr>
        @endforelse

        <x-slot:pagination>
            <x-table-pagination :paginator="$ingresos" label="Paginación de ingresos de Taller" />
        </x-slot:pagination>
    </x-data-table>

    @if ($mostrarNuevoIngreso)
        <livewire:taller.ingresos.formulario :en-modal="true" />
    @elseif ($ingresoDetalle !== null)
        <livewire:taller.ingresos.formulario :ingreso="$ingresoDetalle" :en-modal="true" :key="'detalle-ingreso-'.$ingresoDetalle->id" />
    @endif
</div>
