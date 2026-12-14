<div>
    <x-page-header class="mb-6" section="Gestión de taller" icon="search"
        title="Diagnóstico técnico" description="Registra un diagnóstico cuando un equipo con hoja de servicio presente una falla que requiera revisión de sus piezas." />

    @if (session('mensaje') && $servicioGuardadoId !== null)
        <div role="status" class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
            <span>{{ session('mensaje') }}</span>
            @if (auth()->user()->can('taller.diagnostico.imprimir'))
                <a href="{{ route('taller.diagnostico.imprimir', $servicioGuardadoId) }}" class="secondary-button rounded-full">
                    <x-icon name="printer" /> Ver e imprimir diagnóstico
                </a>
            @endif
        </div>
    @endif

    @php
        $filterLabels = ['tipoEquipo' => 'Tipo de equipo', 'departamento' => 'Departamento',
            'tecnico' => 'Técnico de servicio', 'estado' => 'Diagnóstico'];
        $activeFilters = [];
        foreach ($filterLabels as $field => $label) {
            if (isset($filterOptions[$field][$filters[$field]])) {
                $activeFilters[$field] = $label.': '.$filterOptions[$field][$filters[$field]];
            }
        }
        foreach (['desde' => 'Desde', 'hasta' => 'Hasta'] as $field => $label) {
            if ($filters[$field] !== '') {
                $activeFilters[$field] = $label.': '.$filters[$field];
            }
        }
    @endphp

    <x-data-table id="diagnosticos-taller" label="Equipos con hoja de servicio" :columns="$columnas"
        :visible-columns="$visibleColumns" :sort-column="$sortColumn" :sort-direction="$sortDirection"
        :collapsible-filters="true" :active-filter-count="count($activeFilters)" :export-disabled="$filterErrors->isNotEmpty()"
        default-order-label="hojas más recientes" search-label="Buscar por número de hoja, folio de ingreso, inventario, serie o equipo"
        search-placeholder="N.º de hoja, folio, inventario, serie o equipo…">
        <x-slot:filters>
            @foreach ($filterLabels as $field => $label)
                <x-searchable-select wire:key="diagnosticos-taller-filter-{{ $field }}" id="diagnosticos-taller-filter-{{ $field }}"
                    :label="$label" :options="$filterOptions[$field]" :model="$field" all-label="Todos" />
            @endforeach
            <x-table-date-filters id="diagnosticos-taller" :errors="$filterErrors" date-label="fecha de entrega" />
        </x-slot:filters>

        @if (auth()->user()->can('taller.diagnostico.exportar'))
            <x-slot:export>
                <x-table-export id="diagnosticos-taller" :action="route('taller.diagnostico.exportar')" :buscar="$buscar"
                    :visible-columns="$visibleColumns" :sort-column="$sortColumn" :sort-direction="$sortDirection"
                    :export-filters="$filters" :show-date-fields="false" />
            </x-slot:export>
        @endif

        <x-slot:summary>
            @if ($filterErrors->isNotEmpty())
                <span class="text-red-700">{{ $filterErrors->first() }}</span>
            @else
                Mostrando {{ $servicios->count() }} de {{ $servicios->total() }} hojas de servicio
            @endif
        </x-slot:summary>

        <x-slot:filterChips>
            @foreach ($activeFilters as $field => $label)
                <button type="button" wire:key="diagnosticos-taller-chip-{{ $field }}" wire:click="removeFilter('{{ $field }}')"
                    wire:loading.attr="disabled" aria-label="Quitar filtro {{ $label }}"
                    class="inline-flex min-h-8 max-w-full cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-canvas px-2.5 py-1 text-left text-sm text-ink hover:bg-accent-soft disabled:opacity-50">
                    <span class="min-w-0 wrap-break-word">{{ $label }}</span>
                    <x-icon name="close" class="size-3.5" />
                </button>
            @endforeach
        </x-slot:filterChips>

        @forelse ($servicios as $hoja)
            <tr wire:key="diagnostico-hoja-{{ $hoja->id }}" class="hover:bg-table-hover focus-within:bg-table-hover">
                @foreach ($visibleColumns as $column)
                    <td wire:key="diagnostico-cell-{{ $hoja->id }}-{{ $column }}" class="px-4 py-3 text-ink">
                        @switch($column)
                            @case('id')
                                @if (auth()->user()->can('taller.servicio.imprimir'))
                                    <a href="{{ route('taller.servicio.imprimir', $hoja) }}" class="rounded font-medium whitespace-nowrap hover:text-accent-ink hover:underline"
                                        aria-label="Ver hoja de servicio {{ $hoja->folio() }}">{{ $hoja->folio() }}</a>
                                @endif
                                @break
                            @case('tipo_aparato')
                                <p class="font-medium">{{ $hoja->tipo_aparato ?: 'Tipo sin registrar' }}</p>
                                @if (filled($hoja->marca) || filled($hoja->modelo))
                                    <p class="mt-0.5 text-xs text-muted">{{ trim($hoja->marca.' '.$hoja->modelo) }}</p>
                                @endif
                                @if (filled($hoja->numero_inventario))
                                    <p class="mt-0.5 text-xs text-muted">Inventario {{ $hoja->numero_inventario }}</p>
                                @endif
                                @if (filled($hoja->numero_serie))
                                    <p class="mt-0.5 text-xs text-muted">Serie {{ $hoja->numero_serie }}</p>
                                @endif
                                @break
                            @case('entrega_en')
                                <span class="whitespace-nowrap text-muted">{{ $hoja->entrega_en->format('d/m/Y H:i') }}</span>
                                @break
                            @case('diagnostico_exists')
                                <span @class([
                                    'inline-flex rounded-full px-3 py-1 text-xs font-semibold whitespace-nowrap',
                                    'bg-green-100 text-green-800' => $hoja->diagnostico_exists,
                                    'bg-canvas text-muted' => ! $hoja->diagnostico_exists,
                                ])>{{ \App\Services\DiagnosticosTallerTable::stateLabel($hoja) }}</span>
                                @break
                            @default
                                {{ $hoja->{$column} }}
                        @endswitch
                    </td>
                @endforeach
                <td class="px-4 py-2 text-right">
                    @if ($hoja->diagnostico_exists)
                        <div class="flex items-center justify-end gap-1">
                            @if (auth()->user()->can('taller.diagnostico.editar'))
                                <button type="button" wire:click="editarDiagnostico({{ $hoja->id }})" wire:loading.attr="disabled"
                                    wire:target="editarDiagnostico" aria-haspopup="dialog" aria-label="Editar diagnóstico de la hoja {{ $hoja->folio() }}"
                                    title="Editar diagnóstico" class="icon-button text-accent">
                                    <x-icon name="edit" />
                                </button>
                            @endif
                            @if (auth()->user()->can('taller.diagnostico.imprimir'))
                                <a href="{{ route('taller.diagnostico.imprimir', $hoja) }}" class="icon-button rounded-full"
                                    aria-label="Ver diagnóstico de la hoja {{ $hoja->folio() }}" title="Ver diagnóstico">
                                    <x-icon name="printer" />
                                </a>
                            @endif
                        </div>
                    @else
                        @if (auth()->user()->can('taller.diagnostico.crear'))
                            <button type="button" wire:click="abrirDiagnostico({{ $hoja->id }})" wire:loading.attr="disabled" wire:target="abrirDiagnostico"
                                aria-haspopup="dialog" aria-label="Crear diagnóstico para la hoja {{ $hoja->folio() }}" class="secondary-button rounded-full whitespace-nowrap">
                                <x-icon name="plus" /> Crear diagnóstico
                            </button>
                        @endif
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ count($visibleColumns) + 1 }}" class="px-6 py-12 text-center text-muted">
                    @if ($filterErrors->isNotEmpty())
                        Corrija los filtros para ver las hojas de servicio.
                    @elseif ($activeFilters !== [] || filled(trim($buscar)))
                        No se encontraron hojas de servicio con esta búsqueda y filtros.
                    @else
                        Los equipos aparecerán aquí cuando tengan una hoja de servicio registrada.
                    @endif
                </td>
            </tr>
        @endforelse

        <x-slot:pagination>
            <x-table-pagination :paginator="$servicios" label="Paginación de diagnósticos técnicos" />
        </x-slot:pagination>
    </x-data-table>

    @if ($servicio !== null)
        @include('livewire.taller.diagnostico.modal')
    @endif
</div>
