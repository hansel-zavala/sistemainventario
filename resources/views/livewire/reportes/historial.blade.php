<div class="space-y-6">
    <x-page-header section="Reportes" title="Historial de reportes" icon="history" description="Consulta generaciones y recupera sus parámetros.">
        <x-slot:actions><a class="secondary-button rounded-full" href="{{ route('reportes.index') }}">Volver a reportes</a></x-slot:actions>
    </x-page-header>
    <x-tablas.data-table id="historial-reportes" :columns="$this::COLUMNAS" :visible-columns="$visibleColumns" :persist-local="false" :sortable="false"
        label="Historial de reportes" search-placeholder="Identificador, reporte o usuario" :collapsible-filters="true"
        :active-filter-count="count(array_filter([$tipo,$categoria,$usuario,$formato,$estado,$desde,$hasta]))">
        <x-slot:filters>
            @foreach ($campos as $clave=>[$nombre,$opciones])
                <x-searchable-select id="historial-{{ $clave }}" :model="$clave" :label="$nombre" :options="$opciones" all-label="Todos" />
            @endforeach
            <x-tablas.table-date-filters id="generaciones" :errors="$errores" date-label="fecha de generación" />
        </x-slot:filters>
        <x-slot:summary>{{ $registros->total() }} generaciones</x-slot:summary>
        @forelse ($registros as $item)
            @php
                $reporte=$reportes[$item->report_type];
                $fila=['id'=>$item->referencia(),'tipo'=>$reporte->nombre,'categoria'=>$categorias[$reporte->categoria],
                    'fecha'=>($item->generated_at??$item->created_at)->format($fecha),'usuario'=>$item->author,'formato'=>strtoupper($item->extension()),
                    'cantidad'=>$item->record_count??'—','estado'=>ucfirst($item->status)];
            @endphp
            <tr wire:key="generacion-{{ $item->id }}" class="hover:bg-canvas">
                @foreach (array_intersect_key($fila,array_flip($visibleColumns)) as $campo=>$valor)
                    <td @class(['px-4 text-ink', ($preferencias['compacta']??false)?'py-1':'py-3'])>
                        @if (in_array($campo,['estado','formato']))
                            <span class="rounded-full bg-accent-soft px-2 py-1 text-xs font-semibold text-accent-ink">{{ $valor }}</span>
                        @else
                            {{ $valor }}
                        @endif
                    </td>
                @endforeach
                <td class="px-4 py-2">
                    <button id="ver-{{ $item->id }}" class="icon-button rounded-full" wire:click="verDetalle({{ $item->id }})" aria-label="Ver parámetros de {{ $item->referencia() }}"><x-icon name="eye" /></button>
                </td>
            </tr>
        @empty
            <tr><td colspan="{{ count($visibleColumns)+1 }}" class="p-10 text-center text-muted">No se encontraron generaciones.</td></tr>
        @endforelse
        <x-slot:pagination><x-tablas.table-pagination :paginator="$registros" label="Páginas de generaciones" /></x-slot:pagination>
    </x-tablas.data-table>
    @if ($seleccion)
        @php
            $informe=$reportes[$seleccion->report_type];
            $op=$seleccion->options;
            $datos=['Responsable'=>$seleccion->author,'Fecha y hora'=>($seleccion->generated_at??$seleccion->created_at)->format($fecha),
                'Formato'=>strtoupper($seleccion->extension()),'Registros'=>$seleccion->record_count??'—',
                'Período'=>$informe->periodo($seleccion->filters),...$op['parametros'],
                'Resumen'=>$op['resumen']?($informe->columnas[$op['grupo']]??'Sí'):'No',
                'Gráfico'=>$op['grafico']?'Sí':'No','Detalle'=>$op['detalle']?'Sí':'No',
                'Columnas'=>$op['detalle']?implode(', ',$op['columnas']):'Sin detalle'];
        @endphp
        <x-inventario.inventory-detail-dialog modulo="reportes" id="detalle-generacion" trigger="ver-{{ $seleccion->id }}" :title="$informe->nombre"
            :description="$seleccion->referencia()" label="Detalle de generación" icon="history" :badge="ucfirst($seleccion->status)"
            :badge-tone="$seleccion->status==='generado'?'positive':($seleccion->status==='fallido'?'danger':'warning')" :show-technical-history="false">
            <x-slot:general>
                <dl class="grid gap-x-5 gap-y-3 py-5 sm:grid-cols-2">
                    @foreach ($datos as $campo=>$valor)
                        <div><dt class="text-xs text-muted">{{ $campo }}</dt><dd class="text-sm font-medium wrap-anywhere">{{ $valor }}</dd></div>
                    @endforeach
                </dl>
                <div class="space-y-4 py-5 text-sm">
                    @if ($historial->descargable($seleccion,$informe,auth()->user()))
                        <a class="secondary-button rounded-full" href="{{ route('reportes.original',$seleccion->id) }}" x-data="reportDownload"
                            x-on:click.prevent="download($el.href)" :aria-disabled="busy" :aria-busy="busy">Descargar original</a>
                    @else
                        <p class="text-muted">Archivo original no disponible.</p>
                    @endif
                    <p>Una nueva consulta usará los datos actuales del sistema.</p>
                    <a class="primary-button rounded-full" href="{{ route('reportes.generar',[$informe->clave,'repetir'=>$seleccion->id]) }}">Generar de nuevo</a>
                </div>
            </x-slot:general>
        </x-inventario.inventory-detail-dialog>
    @endif
</div>
