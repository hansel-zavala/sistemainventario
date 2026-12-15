<div class="space-y-6">
    <x-page-header section="Reportes" :title="$reporte->nombre" :description="$reporte->descripcion" :icon="$reporte->icono">
        <x-slot:actions>
            <a href="{{ route('reportes.index') }}" class="secondary-button rounded-full">Volver a reportes</a>
        </x-slot:actions>
    </x-page-header>

    @if ($resultados === null)
        <form wire:submit="consultar" class="space-y-5 rounded-xl border border-line bg-surface p-5 shadow-sm">
            @if ($repetir)
                <p class="rounded-xl bg-accent-soft p-3 text-sm text-accent-ink">Revisa los parámetros recuperados. Los resultados se calcularán con los datos actuales.</p>
            @endif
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
            <fieldset class="space-y-4 border-t border-line pt-3">
                <legend class="pr-4 font-semibold text-ink">Presentación del reporte</legend>
                <div class="flex flex-wrap gap-x-6 gap-y-3">
                    @foreach (['resumen'=>'Resumen estadístico','grafico'=>'Gráfico de barras','detalle'=>'Detalle de registros','firmas'=>'Firmas en PDF'] as $clave=>$nombre)
                        @continue((!$grupos && $clave!=='firmas') || ($clave==='grafico' && !$opciones['resumen']) || ($clave==='firmas' && !in_array('pdf',$reporte->formatos,true)))
                        <label wire:key="opcion-{{ $clave }}" class="flex min-h-11 cursor-pointer items-center gap-2 text-sm font-medium text-ink">
                            <input type="checkbox" role="switch" wire:model.live="opciones.{{ $clave }}" class="h-6 w-11 appearance-none rounded-full bg-line p-1 before:block before:size-4 before:rounded-full before:bg-surface checked:bg-accent checked:before:translate-x-5">
                            {{ $nombre }}
                        </label>
                    @endforeach
                </div>
                <div class="grid gap-4 sm:grid-cols-3">
                    @foreach (['grupo'=>['Agrupar resumen por',$grupos], 'orden'=>['Orden de los grupos',['mayor'=>'Mayor cantidad','menor'=>'Menor cantidad','nombre'=>'Nombre']], 'orientacion'=>['Orientación del PDF',['auto'=>'Automática','vertical'=>'Vertical','horizontal'=>'Horizontal']]] as $clave=>[$nombre,$lista])
                        @continue($clave==='orientacion' ? !in_array('pdf',$reporte->formatos,true) : !$opciones['resumen'])
                        <label wire:key="presentacion-{{ $clave }}" class="text-sm font-medium text-muted">{{ $nombre }}
                            <select wire:model="opciones.{{ $clave }}" class="mt-2 block min-h-11 w-full rounded-full border border-line bg-field px-4 text-ink">
                                @foreach ($lista as $valor=>$texto)<option value="{{ $valor }}">{{ $texto }}</option>@endforeach
                            </select>
                        </label>
                    @endforeach
                </div>
                @if ($opciones['detalle'] && count($obligatorias)<count($reporte->columnas))
                    <details>
                        <summary class="cursor-pointer text-sm font-semibold text-accent-ink">Seleccionar columnas</summary>
                        <div class="mt-3 grid gap-3 sm:grid-cols-3">
                            @foreach ($reporte->columnas as $clave=>$nombre)
                                <label class="flex items-center gap-2 text-sm text-ink">
                                    <input class="size-4 accent-accent" type="checkbox" wire:model="opciones.columnas" value="{{ $clave }}" @disabled(isset($obligatorias[$clave]))>
                                    {{ $nombre }}
                                </label>
                            @endforeach
                        </div>
                    </details>
                @endif
                @error('opciones')<p role="alert" class="text-sm text-red-700">{{ $message }}</p>@enderror
            </fieldset>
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
            <div class="flex flex-wrap items-center gap-2" x-data="{
                ocupado:'', aviso:'',
                async descargar(url,formato,datos) {
                    if (this.ocupado) return;
                    this.ocupado=formato;
                    this.aviso='Generando '+formato+'…';
                    try {
                        const respuesta=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':datos.token},body:JSON.stringify(datos)});
                        if (!respuesta.ok || !respuesta.headers.get('content-disposition')) throw new Error();
                        const enlace=document.createElement('a');
                        enlace.href=URL.createObjectURL(await respuesta.blob());
                        enlace.download=respuesta.headers.get('content-disposition').split('filename=')[1].replaceAll('&quot;','');
                        enlace.click();
                        setTimeout(()=>URL.revokeObjectURL(enlace.href),60000);
                        this.aviso='Reporte generado correctamente.';
                    } catch {
                        this.aviso='No se pudo generar el reporte. Revisa tus permisos y filtros e inténtalo de nuevo.';
                    } finally { this.ocupado=''; }
                }
            }">
                <span role="status" class="text-sm text-muted" x-text="aviso"></span>
                <button type="button" wire:click="modificar" class="secondary-button rounded-full">Modificar filtros</button>
                @if ($resultados->total())
                    @foreach ($formatos as $formato)
                        @can('reportes.'.$formato)
                            <button type="button" wire:key="exportar-{{ $formato }}" :disabled="!!ocupado" class="{{ $loop->first ? 'primary-button' : 'secondary-button' }} rounded-full"
                                x-on:click="descargar(@js(route('reportes.exportar', [$tipo,$formato])), @js(strtoupper($formato)), @js(['token'=>csrf_token(),'filtros'=>$aplicados,'opciones'=>$opciones]))">
                                <x-icon name="download" class="size-4" /> {{ $formato === 'pdf' ? 'Guardar PDF' : 'Exportar Excel' }}
                            </button>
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
        @if (!$resultados->total())
            <div class="space-y-2 rounded-xl border border-line bg-surface p-10 text-center">
                <x-icon name="search" class="mx-auto size-8 text-accent" />
                <h3 class="font-semibold text-ink">No se encontraron registros.</h3>
                <p class="text-sm text-muted">No existen registros que coincidan con los filtros seleccionados.</p>
            </div>
        @endif
        @if ($resumen)
            <x-reportes.resumen :grupos="$resumen" :titulo="$grupos[$opciones['grupo']]" :grafico="$opciones['grafico']" />
        @endif
        @if ($opciones['detalle'] && $resultados->total())
        <x-data-table id="vista-previa" :label="$reporte->nombre" :columns="$columnas"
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
                    @foreach ($columnas as $clave => $etiqueta)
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
        @else
            <p class="text-sm text-muted">{{ $resultados->total() }} registros · {{ $reporte->periodo($aplicados) }} · Consulta del {{ now()->format('d/m/Y H:i') }}</p>
            @foreach ($aplicados as $clave=>$valor)
                <span class="rounded-full bg-accent-soft px-3 py-1 text-sm text-accent-ink">{{ $campos[$clave]['etiqueta']??ucfirst($clave) }} · {{ $campos[$clave]['opciones'][$valor]??$valor }}</span>
            @endforeach
        @endif
    @endif
</div>
