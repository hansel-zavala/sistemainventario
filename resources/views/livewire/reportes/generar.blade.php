<div class="space-y-6">
    <x-page-header section="Reportes" :title="$reporte->nombre" :description="$reporte->descripcion" :icon="$reporte->icono">
        <x-slot:actions>
            <a href="{{ route('reportes.index') }}" class="secondary-button rounded-full">Volver a reportes</a>
        </x-slot:actions>
    </x-page-header>

    @if ($resultados === null)
        <form wire:submit="consultar" class="space-y-5 rounded-xl border border-line bg-surface p-5 shadow-sm">
            @if ($campos || $reporte->historico)
                <h2 class="font-semibold text-ink">Filtros del reporte</h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($campos as $clave => $campo)
                        <div wire:key="filtro-{{ $clave }}">
                            <x-searchable-select id="filtro-{{ $clave }}" :label="$campo['etiqueta']" :options="$campo['opciones']"
                                model="filtros.{{ $clave }}" all-label="Todos"
                                :error-id="$errors->has('filtros.'.$clave) ? 'error-'.$clave : null" />
                            @error('filtros.'.$clave)
                                <p id="error-{{ $clave }}" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                    @if ($reporte->historico)
                        <fieldset class="col-span-full flex flex-wrap gap-2">
                            <legend class="mb-2 text-sm font-medium text-muted">Período de consulta</legend>
                            @foreach ($this::PERIODOS as $periodo => $nombre)
                                <button type="button" wire:key="periodo-{{ $periodo }}" wire:click="elegirPeriodo('{{ $periodo }}')"
                                    class="secondary-button rounded-full">{{ $nombre }}</button>
                            @endforeach
                        </fieldset>
                        <x-table-date-filters id="periodo" :errors="$erroresFechas" date-label="período de consulta" />
                    @endif
                </div>
            @endif
            @error('filtros')
                <p role="alert" class="text-sm text-red-700">{{ $message }}</p>
            @enderror
            <div class="flex flex-wrap justify-end gap-3">
                @if ($campos || $reporte->historico)
                    <button type="button" wire:click="limpiar" class="secondary-button rounded-full">Limpiar filtros</button>
                @endif
                <button type="submit" wire:loading.attr="disabled" class="primary-button rounded-full">
                    <span wire:loading.remove wire:target="consultar">Generar vista previa</span>
                    <span wire:loading wire:target="consultar">Generando vista previa…</span>
                </button>
            </div>
        </form>
    @else
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-ink">Vista previa</h2>
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="modificar" class="secondary-button rounded-full">Modificar filtros</button>
                @if ($resultados->total())
                    @foreach ($formatos as $formato)
                        @can('reportes.'.$formato)
                            <a wire:key="exportar-{{ $formato }}" class="primary-button rounded-full"
                                href="{{ route('reportes.exportar', ['tipo' => $tipo, 'formato' => $formato, 'filtros' => $aplicados]) }}"
                                @if ($formato === 'pdf') target="_blank" rel="noopener" @endif>
                                {{ $formato === 'pdf' ? 'Imprimir / Guardar PDF' : 'Exportar Excel' }}
                            </a>
                        @endcan
                    @endforeach
                @endif
            </div>
        </div>
        @if ($resultados->total() && $formatos)
            <p class="text-sm text-muted">La exportación incluye todas las páginas con los datos actualizados al momento de generar el documento.</p>
        @elseif ($resultados->total() && $reporte->formatos)
            <p class="text-sm text-muted">Para exportar, selecciona un tipo de movimiento que tengas permiso de exportar.</p>
        @endif
        <x-data-table id="vista-previa" :label="$reporte->nombre" :columns="$reporte->columnas"
            :show-search="false" :show-columns="false" :sortable="false" :show-actions="false">
            <x-slot:summary>
                @foreach ($totales as $etiqueta => $total)
                    {{ $etiqueta }} {{ $total }} ·
                @endforeach
                {{ $resultados->total() }} {{ $resultados->total() === 1 ? 'registro' : 'registros' }} · Consulta del {{ now()->format('d/m/Y H:i') }}
                @if ($reporte->historico && ! isset($aplicados['desde']) && ! isset($aplicados['hasta']))
                    · Todo el historial
                @endif
            </x-slot:summary>
            <x-slot:filterChips>
                @foreach ($aplicados as $clave => $valor)
                    <span wire:key="aplicado-{{ $clave }}" class="rounded-full bg-accent-soft px-3 py-1 text-accent-ink">
                        {{ $campos[$clave]['etiqueta'] ?? ucfirst($clave) }} · {{ $campos[$clave]['opciones'][$valor] ?? $valor }}
                    </span>
                @endforeach
            </x-slot:filterChips>
            @forelse ($resultados as $fila)
                <tr wire:key="fila-{{ $resultados->currentPage() }}-{{ $loop->index }}" class="hover:bg-canvas">
                    @foreach ($reporte->columnas as $clave => $etiqueta)
                        <td class="px-4 py-3 text-ink">{{ $fila[$clave] ?? 'Sin registrar' }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($reporte->columnas) }}" class="px-6 py-12 text-center text-muted">No hay registros para los filtros seleccionados.</td></tr>
            @endforelse
            @if ($resultados->hasPages())
                <x-slot:pagination>
                    <x-table-pagination :paginator="$resultados" label="Páginas de la vista previa" />
                </x-slot:pagination>
            @endif
        </x-data-table>
    @endif
</div>
