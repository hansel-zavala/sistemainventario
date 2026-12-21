<div class="space-y-4">
    <section aria-labelledby="titulo-ingreso-atencion" class="space-y-5 rounded-xl border border-line bg-surface p-4 sm:p-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="titulo-ingreso-atencion" class="text-lg font-semibold">
                {{ $corrigiendo ? 'Editar ingreso' : ($ingreso?->emitido() ? 'Hoja de ingreso' : ($ingreso ? 'Editar borrador' : 'Nuevo ingreso')) }}
            </h2>

            @if ($ingreso?->emitido() && ! $editable)
                <div class="ml-auto flex flex-wrap justify-end gap-2">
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
                    @if ($ingreso->firmado())
                        @if (auth()->user()->can($ingreso->servicio ? 'taller.servicio.ver' : 'taller.servicio.crear'))
                            <a href="{{ route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'servicio']) }}" class="primary-button">
                                Continuar a Servicio <x-icon name="arrow-right" class="size-4" />
                            </a>
                        @endif
                    @endif
                </div>
            @endif
        </header>

        @include('livewire.taller.ingresos.contenido')
    </section>

    @if ($tipoCatalogo !== '')
        <x-catalogos.catalogo-rapido-equipo id="catalogo-taller" :tipo="$tipoCatalogo" :categoria="$categoriaCatalogo" searchable
            :opciones="$opcionesCatalogoExistente" :vinculable="$catalogoVinculable" :vincular-existente="$vincularExistente" />
    @endif
</div>
