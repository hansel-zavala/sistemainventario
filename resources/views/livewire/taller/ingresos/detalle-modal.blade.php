<div>
    <dialog wire:key="modal-detalle-ingreso" wire:ignore.self
        x-data="{
            estadoCopia: '',
            async copiarIdentificador(valor, etiqueta) {
                try {
                    await navigator.clipboard.writeText(valor)
                    this.estadoCopia = etiqueta + ' copiado.'
                } catch {
                    this.estadoCopia = 'No se pudo copiar el identificador.'
                }
            },
        }"
        x-init="$el.showModal(); $wire.$watch('corrigiendo', () => $nextTick(() => {
            $refs.contenidoDetalle.scrollTop = 0;
            $refs.tituloDetalle.focus();
        }))"
        x-on:cancel.prevent="$refs.cerrarDetalle.click()" aria-labelledby="titulo-modal-detalle-ingreso" aria-describedby="estado-modal-detalle-ingreso"
        class="m-auto max-h-none w-fit max-w-[calc(100%-1.5rem)] overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-xl backdrop:bg-overlay sm:max-w-[calc(100%-2rem)]">
        <div @class([
            'flex max-h-[calc(100dvh-1.5rem-2px)] w-[calc(100vw-1.5rem-2px)] flex-col sm:max-h-[calc(100dvh-2rem-2px)] sm:w-[calc(100vw-2rem-2px)]',
            'max-w-4xl' => $editable || $altaAnterior,
            'max-w-xl' => ! $editable && ! $altaAnterior,
        ])>
            <header class="shrink-0 border-b border-line px-4 py-3 sm:px-5 sm:py-4">
                <div class="flex items-start gap-3">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-accent-soft text-accent-ink">
                        <x-icon name="audit" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <h2 id="titulo-modal-detalle-ingreso" x-ref="tituloDetalle" tabindex="-1" class="text-lg leading-tight font-semibold">
                            {{ $corrigiendo ? 'Editar ingreso' : 'Detalle de ingreso' }}
                        </h2>
                        <p class="mt-1 text-sm text-muted">{{ $editable ? 'Completa los datos de recepción del equipo.' : 'Consulta la información y recepción del equipo.' }}</p>
                    </div>
                    <button type="button" x-ref="cerrarDetalle" autofocus aria-label="Cerrar detalle del ingreso"
                        x-on:click="$wire.corrigiendo || $wire.mostrarAlta || $wire.archivo || $wire.confirmarFirma
                            ? $dispatch('confirm-action', { type: 'discard', description: 'Se perderán los cambios sin guardar de este ingreso.', run: () => $wire.$parent.cerrarDetalleIngreso() })
                            : $wire.$parent.cerrarDetalleIngreso()"
                        wire:loading.attr="disabled" wire:target="emitir, adjuntarFirma, archivo, vincularInventario, darDeAlta"
                        class="icon-button rounded-full disabled:cursor-not-allowed disabled:opacity-60">
                        <x-icon name="close" class="size-4" />
                    </button>
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2">
                    @if ($ingreso->emitido())
                        <p class="flex flex-wrap items-center gap-x-1.5 text-xs text-muted">
                            Orden de ingreso <span class="text-sm font-semibold text-ink">{{ $ingreso->folio }}</span>
                        </p>
                    @endif
                    <p id="estado-modal-detalle-ingreso" @class([
                        'ml-auto inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold',
                        'bg-emerald-100 text-emerald-800' => $ingreso->firmado(),
                        'bg-amber-100 text-amber-900' => $ingreso->emitido() && ! $ingreso->firmado(),
                        'bg-canvas text-muted' => ! $ingreso->emitido(),
                    ])>
                        <x-icon :name="$ingreso->firmado() ? 'check' : ($ingreso->emitido() ? 'clock' : 'edit')" class="size-3.5" />
                        {{ $ingreso->estado() }}
                        @if ($corrigiendo) · Revisión {{ $ingreso->revision }} @endif
                    </p>
                </div>
            </header>

            <div x-ref="contenidoDetalle" class="min-h-0 space-y-4 overflow-y-auto overscroll-contain p-4 sm:px-5">
                @include('livewire.taller.ingresos.contenido')
            </div>

            @unless ($editable)
                <footer class="flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-line bg-surface px-4 py-3 sm:px-5">
                    @if ($ingreso->firmado())
                        @if (auth()->user()->can('taller.ingresos.descargar-firmado'))
                            <a href="{{ route('taller.ingresos.firmado', $ingreso) }}" class="secondary-button rounded-full">
                                <x-icon name="download" class="size-4" /> Descargar hoja firmada
                            </a>
                        @endif
                    @else
                        @if (auth()->user()->can('taller.ingresos.editar'))
                            <button type="button" wire:click="corregir" wire:loading.attr="disabled" wire:target="corregir, adjuntarFirma, archivo"
                                class="secondary-button rounded-full">
                                <x-icon name="edit" class="size-4" /> Editar ingreso
                            </button>
                        @endif
                    @endif
                    @if (auth()->user()->can('taller.ingresos.imprimir'))
                        <a href="{{ route('taller.ingresos.imprimir', $ingreso) }}" target="_blank" rel="noopener" class="secondary-button rounded-full">
                            <x-icon name="printer" class="size-4" /> Imprimir hoja
                        </a>
                    @endif
                    @if ($servicioDelIngreso)
                        @if (auth()->user()->can('taller.pases.crear'))
                            <a href="{{ route('taller.salidas.index', ['servicio' => $servicioDelIngreso->id]) }}" class="secondary-button rounded-full">
                                <x-icon name="exit" class="size-4" /> Pase de salida
                            </a>
                        @endif
                        @if (auth()->user()->can('taller.servicio.imprimir'))
                            <a href="{{ route('taller.servicio.imprimir', $servicioDelIngreso) }}" class="primary-button rounded-full">
                                <x-icon name="printer" class="size-4" /> Ver e imprimir hoja de servicio
                            </a>
                        @endif
                    @else
                        @if (auth()->user()->can('taller.servicio.crear'))
                            <a href="{{ route('taller.servicio.index', ['ingreso' => $ingreso->id]) }}" class="primary-button rounded-full">
                                <x-icon name="audit" class="size-4" /> Crear hoja de servicio
                            </a>
                        @endif
                    @endif
                </footer>
            @endunless
        </div>
    </dialog>

    @if ($tipoCatalogo !== '')
        <x-catalogos.catalogo-rapido-equipo id="catalogo-taller" :tipo="$tipoCatalogo" :categoria="$categoriaCatalogo" searchable
            :opciones="$opcionesCatalogoExistente" :vinculable="$catalogoVinculable" :vincular-existente="$vincularExistente" />
    @endif
</div>
