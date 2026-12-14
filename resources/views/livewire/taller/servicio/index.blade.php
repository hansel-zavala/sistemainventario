<div class="space-y-5">
    <x-page-header section="Gestión de taller" icon="audit"
        title="Servicio" description="Registra el trabajo de Informática y emite la hoja de servicio.">
        <x-slot:actions>
            @if (auth()->user()->can('taller.servicio.crear'))
                <button type="button" wire:click="nuevaHoja" wire:loading.attr="disabled" wire:target="nuevaHoja" aria-haspopup="dialog" class="primary-button">
                    <x-icon name="plus" class="size-4" /> Nueva hoja de servicio
                </button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($servicioGuardado)
        <div @class([
            'flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3 text-sm',
            'border-emerald-200 bg-emerald-50 text-emerald-900' => ! $servicioYaExistia,
            'border-amber-200 bg-amber-50 text-amber-900' => $servicioYaExistia,
        ])>
            <p role="status" class="flex items-center gap-2">
                <x-icon :name="$servicioYaExistia ? 'info' : 'check'" class="size-4" />
                @if ($servicioYaExistia)
                    Este ingreso ya tiene una hoja de servicio. Hoja {{ $servicioGuardado->folio() }}.
                @elseif ($servicioEditado)
                    Cambios guardados en la hoja {{ $servicioGuardado->folio() }}.
                @else
                    Hoja {{ $servicioGuardado->folio() }} registrada.
                @endif
            </p>
            @if (auth()->user()->can('taller.servicio.imprimir'))
                <a href="{{ route('taller.servicio.imprimir', $servicioGuardado) }}" class="secondary-button rounded-full">
                    <x-icon name="printer" class="size-4" /> Ver e imprimir copias
                </a>
            @endif
        </div>
    @endif

    @php
        $columns = \App\Services\ServiciosTallerTable::COLUMNS;
        $filterLabels = ['departamento' => $columns['departamento'], 'tecnico' => $columns['tecnico'], 'estado' => $columns['estado'], 'desde' => 'Desde', 'hasta' => 'Hasta'];
        $activeFilters = array_filter($filters, static fn (string $value): bool => $value !== '');
    @endphp

    <x-data-table id="servicios-taller" label="Seguimiento de servicios" :columns="$columns"
        :visible-columns="$visibleColumns" :sort-column="$sortColumn" :sort-direction="$sortDirection"
        :collapsible-filters="true" :active-filter-count="count($activeFilters)" :export-disabled="$filterErrors->isNotEmpty()"
        default-order-label="registros más recientes" search-label="Buscar servicios" search-placeholder="Folio, departamento, usuario o inventario...">
        <x-slot:filters>
            @foreach ($opciones as $field => $options)
                <x-searchable-select wire:key="servicios-taller-filter-{{ $field }}" id="servicios-taller-filter-{{ $field }}"
                    :label="$filterLabels[$field]" :options="$options" :model="$field" all-label="Todos" />
            @endforeach
            <x-table-date-filters id="servicios-taller" :errors="$filterErrors" date-label="fecha de entrega" />
        </x-slot:filters>

        @if (auth()->user()->can('taller.servicio.exportar'))
            <x-slot:export>
                <x-table-export id="servicios-taller" :action="route('taller.servicio.exportar')" :buscar="$buscar"
                    :visible-columns="$visibleColumns" :sort-column="$sortColumn" :sort-direction="$sortDirection"
                    :export-filters="$filters" :show-date-fields="false" />
            </x-slot:export>
        @endif

        <x-slot:summary>
            @if ($filterErrors->isNotEmpty())
                <span class="text-red-700">{{ $filterErrors->first() }}</span>
            @else
                Mostrando {{ $servicios->count() }} de {{ $servicios->total() }} registros
            @endif
        </x-slot:summary>

        <x-slot:filterChips>
            @foreach ($activeFilters as $field => $value)
                @php
                    $filterValue = $opciones[$field][$value] ?? $value;
                @endphp
                <button type="button" wire:key="servicios-taller-chip-{{ $field }}" wire:click="removeFilter('{{ $field }}')"
                    wire:loading.attr="disabled" aria-label="Quitar filtro {{ $filterLabels[$field] }}: {{ $filterValue }}"
                    class="inline-flex min-h-8 max-w-full cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-canvas px-2.5 py-1 text-left text-sm text-ink hover:bg-accent-soft disabled:opacity-50">
                    <span class="min-w-0 wrap-break-word">{{ $filterLabels[$field] }}: {{ $filterValue }}</span>
                    <x-icon name="close" class="size-3.5" />
                </button>
            @endforeach
        </x-slot:filterChips>

        @forelse ($servicios as $servicio)
            @php
                $values = \App\Services\ServiciosTallerTable::values($servicio);
                $pendiente = $servicio->estado === 'pendiente';
                $rowKey = $servicio->ingreso_id !== null ? 'ingreso-'.$servicio->ingreso_id : 'hoja-'.$servicio->servicio_id;
            @endphp
            <tr wire:key="servicio-{{ $rowKey }}" class="hover:bg-table-hover focus-within:bg-table-hover">
                @foreach ($visibleColumns as $column)
                    <td wire:key="servicio-{{ $rowKey }}-{{ $column }}" @class([
                        'px-4 py-3 text-sm text-ink', 'font-semibold tabular-nums' => $column === 'folio',
                        'whitespace-nowrap tabular-nums' => $column === 'entrega',
                    ])>
                        @if ($column === 'estado')
                            <span @class([
                                'inline-flex w-fit items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap',
                                'bg-amber-100 text-amber-900' => $pendiente,
                                'bg-emerald-100 text-emerald-900' => ! $pendiente,
                            ])>
                                <x-icon :name="$pendiente ? 'clock' : 'check'" class="size-3.5" />
                                {{ $values[$column] }}
                            </span>
                        @else
                            {{ $values[$column] === '' ? '—' : $values[$column] }}
                            @if ($column === 'folio' && ! $pendiente && $servicio->folio_ingreso !== null)
                                <span class="mt-1 block text-xs font-normal text-muted">Ingreso {{ $servicio->folio_ingreso }}</span>
                            @endif
                        @endif
                    </td>
                @endforeach
                <td class="px-4 py-3 text-right">
                    @if ($pendiente)
                        @if (auth()->user()->can('taller.servicio.crear'))
                            <button type="button" wire:click="crearDesdeIngreso({{ $servicio->ingreso_id }})" wire:loading.attr="disabled"
                                aria-haspopup="dialog" aria-label="Crear hoja de servicio para {{ $servicio->folio_ingreso }}"
                                class="secondary-button rounded-full whitespace-nowrap">
                                <x-icon name="plus" class="size-4" /> Crear hoja de servicio
                            </button>
                        @endif
                    @else
                        <div class="flex justify-end gap-1">
                            @if (auth()->user()->can('taller.servicio.editar'))
                                <button type="button" wire:click="editarHoja({{ $servicio->servicio_id }})"
                                    wire:loading.attr="disabled" wire:target="editarHoja" aria-haspopup="dialog"
                                    aria-label="Editar hoja {{ $values['folio'] }}" title="Editar hoja" class="icon-button text-accent">
                                    <x-icon name="edit" />
                                </button>
                            @endif
                            @if (auth()->user()->can('taller.servicio.imprimir'))
                                <a href="{{ route('taller.servicio.imprimir', $servicio->servicio_id) }}" class="icon-button rounded-full" aria-label="Ver e imprimir hoja {{ $values['folio'] }}" title="Ver e imprimir hoja">
                                    <x-icon name="printer" />
                                </a>
                            @endif
                        </div>
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ count($visibleColumns) + 1 }}" class="px-4 py-10 text-center text-sm text-muted">
                    @if ($filterErrors->isNotEmpty())
                        Corrija los filtros para ver los servicios.
                    @elseif ($activeFilters !== [] || filled(trim($buscar)))
                        No se encontraron servicios con estos filtros.
                    @else
                        Todavía no hay servicios registrados ni ingresos pendientes.
                    @endif
                </td>
            </tr>
        @endforelse
        <x-slot:pagination>
            <x-table-pagination :paginator="$servicios" label="Paginación de servicios" />
        </x-slot:pagination>
    </x-data-table>

    @if ($token !== null)
        @include('livewire.taller.servicio.modal')
    @endif
</div>
