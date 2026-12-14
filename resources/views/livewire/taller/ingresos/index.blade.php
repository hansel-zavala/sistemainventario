<div class="space-y-6" x-data
    x-on:taller-ingreso-modal-cerrado.window="$nextTick(() => {
        const id = $event.detail.ingresoId
        const editar = document.getElementById('editar-ingreso-' + id)
        const ver = document.getElementById('ver-ingreso-' + id)
        const destino = ($event.detail.desdeEdicion ? editar : ver) ?? editar ?? ver ?? $refs.nuevoIngreso
        destino.focus()
    })">
    <x-page-header section="Gestión de taller" icon="entry"
        :title="$enAtencion ? 'Atención de Taller' : 'Ingresos de Taller'"
        :description="$enAtencion ? 'Inicia una atención o retómala desde su folio de ingreso.' : 'Recepción de equipos para revisión, mantenimiento y otros servicios técnicos.'">
        <x-slot:actions>
            @if ($enAtencion)
                @if (auth()->user()->can('taller.ingresos.crear'))
                    <a href="{{ route('taller.atencion.nueva') }}" class="primary-button">
                        <x-icon name="plus" class="size-4" /> Nueva atención
                    </a>
                @endif
            @else
                @if (auth()->user()->can('taller.ingresos.crear'))
                    <button type="button" x-ref="nuevoIngreso" wire:click="abrirNuevoIngreso" wire:loading.attr="disabled" wire:target="abrirNuevoIngreso"
                        aria-haspopup="dialog" class="primary-button">
                        <x-icon name="plus" class="size-4" /> Nuevo ingreso
                    </button>
                @endif
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($borradorGuardadoId !== null)
        <div role="status" class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            Se guardó el borrador.
            @if (auth()->user()->can('taller.ingresos.detalle'))
                <button type="button" wire:click="verIngreso({{ $borradorGuardadoId }})" wire:loading.attr="disabled"
                    wire:target="verIngreso" aria-haspopup="dialog" class="cursor-pointer font-semibold underline disabled:opacity-60">Abrir borrador</button>
            @endif
        </div>
    @endif

    @php
        $columns = \App\Services\IngresosTallerTable::columns($enAtencion);
        $tablaId = $enAtencion ? 'atencion-taller' : 'ingresos-taller';
        $columnSelects = [
            'tipoEquipo' => [$columns['tipo_equipo'], $typeOptions],
            'departamentoId' => [$columns['departamento_nombre'], $departmentOptions],
            'filtroEstado' => [$enAtencion ? 'Estado de ingreso' : 'Estado', \App\Models\IngresoTaller::ESTADOS_INGRESO],
        ];
        if ($enAtencion) {
            $columnSelects['estadoAtencion'] = ['Estado de atención', \App\Services\IngresosTallerTable::ESTADOS_ATENCION];
            $columnSelects['etapaAtencion'] = ['Etapa de atención', \App\Services\IngresosTallerTable::ETAPAS_ATENCION];
        }
        $activeFilters = [];
        foreach ($columnSelects as $field => [$label, $options]) {
            if (isset($options[$filters[$field]])) {
                $activeFilters[$field] = $label.': '.$options[$filters[$field]];
            }
        }
        foreach (['desde' => 'Desde', 'hasta' => 'Hasta'] as $field => $label) {
            if ($filters[$field] !== '') {
                $activeFilters[$field] = $label.': '.$filters[$field];
            }
        }
    @endphp

    <x-data-table :id="$tablaId" :label="$enAtencion ? 'Atenciones de Taller' : 'Ingresos registrados'" :columns="$columns"
        :visible-columns="$visibleColumns" :sort-column="$sortColumn" :sort-direction="$sortDirection"
        :collapsible-filters="true" :active-filter-count="count($activeFilters)" :export-disabled="$filterErrors->isNotEmpty()"
        search-label="Buscar por folio o número de inventario" search-placeholder="Folio o número de inventario...">
        <x-slot:filters>
            @foreach ($columnSelects as $field => [$label, $options])
                <x-searchable-select wire:key="{{ $tablaId }}-filter-{{ $field }}" id="{{ $tablaId }}-filter-{{ $field }}"
                    :label="$label" :options="$options" :model="$field" :all-label="in_array($field, ['estadoAtencion', 'etapaAtencion'], true) ? 'Todas' : 'Todos'"
                    :class="! $enAtencion && $field === 'filtroEstado' ? 'sm:col-span-2' : ''" />
            @endforeach
            <x-table-date-filters :id="$tablaId" :errors="$filterErrors" date-label="fecha de ingreso" />
        </x-slot:filters>

        @if (auth()->user()->can('taller.ingresos.exportar'))
            <x-slot:export>
                <x-table-export :id="$tablaId" :action="route($enAtencion ? 'taller.atencion.exportar' : 'taller.ingresos.exportar')" :buscar="$buscar"
                    :visible-columns="$visibleColumns" :sort-column="$sortColumn" :sort-direction="$sortDirection"
                    :export-filters="$filters" :show-date-fields="false" />
            </x-slot:export>
        @endif

        <x-slot:summary>
            @if ($filterErrors->isNotEmpty())
                <span id="{{ $tablaId }}-filter-error" class="text-red-700">{{ $filterErrors->first() }}</span>
            @else
                Mostrando {{ $ingresos->count() }} de {{ $ingresos->total() }} {{ $enAtencion ? 'atenciones' : 'ingresos encontrados' }}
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
            <tr wire:key="ingresos-taller-row-{{ $ingreso->id }}" class="hover:bg-table-hover focus-within:bg-table-hover">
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
                                @if ($enAtencion)
                                    <span @class([
                                        'inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold',
                                        'bg-emerald-50 text-emerald-800' => \App\Services\IngresosTallerTable::atencionCompletada($ingreso),
                                        'bg-accent-soft text-accent-ink' => ! \App\Services\IngresosTallerTable::atencionCompletada($ingreso),
                                    ])>{{ \App\Services\IngresosTallerTable::etapaAtencion($ingreso) }}</span>
                                @else
                                    <span @class([
                                        'inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold',
                                        'bg-emerald-50 text-emerald-800' => $ingreso->firmado(),
                                        'bg-amber-50 text-amber-800' => $ingreso->emitido() && ! $ingreso->firmado(),
                                        'bg-canvas text-muted' => ! $ingreso->emitido() && ! $ingreso->firmado(),
                                    ])>{{ $ingreso->estado() }}</span>
                                @endif
                                @break
                        @endswitch
                    </td>
                @endforeach
                <td class="px-4 py-3 text-right">
                    @if ($enAtencion)
                        @if (auth()->user()->can('taller.ingresos.detalle'))
                            <a href="{{ route('taller.atencion.ver', $ingreso) }}" class="secondary-button rounded-full whitespace-nowrap"
                                aria-label="Abrir atención {{ $ingreso->folio ?? 'del borrador '.$ingreso->id }}">
                                <x-icon name="arrow-right" class="size-4" /> Abrir atención
                            </a>
                        @endif
                    @else
                    <div class="flex justify-end gap-1">
                        @if ($ingreso->emitido())
                            @if (auth()->user()->can('taller.ingresos.detalle'))
                                <button type="button" id="ver-ingreso-{{ $ingreso->id }}" wire:click="verIngreso({{ $ingreso->id }})"
                                    wire:loading.attr="disabled" wire:target="verIngreso, editarIngreso" aria-haspopup="dialog"
                                    title="Ver ingreso" aria-label="Ver ingreso {{ $ingreso->folio }}"
                                    class="icon-button disabled:cursor-not-allowed disabled:opacity-60">
                                    <x-icon name="eye" />
                                </button>
                            @endif
                        @endif
                        @unless ($ingreso->firmado())
                            @if (auth()->user()->can('taller.ingresos.detalle') && auth()->user()->can('taller.ingresos.editar'))
                                <button type="button" id="editar-ingreso-{{ $ingreso->id }}" wire:click="editarIngreso({{ $ingreso->id }})"
                                    wire:loading.attr="disabled" wire:target="verIngreso, editarIngreso" aria-haspopup="dialog"
                                    title="Editar" aria-label="Editar {{ $ingreso->emitido() ? 'ingreso '.$ingreso->folio : 'borrador '.$ingreso->id }}"
                                    class="icon-button text-accent disabled:cursor-not-allowed disabled:opacity-60">
                                    <x-icon name="edit" />
                                </button>
                            @endif
                        @endunless
                    </div>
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

    @if (! $enAtencion && $mostrarNuevoIngreso)
        <livewire:taller.ingresos.formulario :en-modal="true" />
    @elseif (! $enAtencion && $ingresoDetalle !== null)
        <livewire:taller.ingresos.formulario :ingreso="$ingresoDetalle" :en-modal="true" :editar="$editandoIngreso"
            :key="'detalle-ingreso-'.$ingresoDetalle->id.'-'.(int) $editandoIngreso" />
    @endif
</div>
