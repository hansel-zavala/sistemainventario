<div>
    <dialog wire:key="modal-detalle-ingreso" wire:ignore.self x-data
        x-init="$el.showModal(); $wire.$watch('corrigiendo', () => $nextTick(() => {
            $refs.contenidoDetalle.scrollTop = 0;
            $refs.tituloDetalle.focus();
        }))"
        x-on:cancel.prevent="$refs.cerrarDetalle.click()" aria-labelledby="titulo-modal-detalle-ingreso" aria-describedby="estado-modal-detalle-ingreso"
        class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-4xl overflow-hidden rounded-2xl border border-neutral-200 bg-white text-neutral-900 shadow-xl backdrop:bg-black/50">
        <div class="flex max-h-[calc(100dvh-2rem-2px)] flex-col">
            <header class="flex shrink-0 items-start gap-3 border-b border-neutral-200 p-4 sm:px-5">
                <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-neutral-100">
                    <x-icon name="eye" class="size-4" />
                </span>
                <div class="min-w-0 flex-1">
                    <h2 id="titulo-modal-detalle-ingreso" x-ref="tituloDetalle" tabindex="-1" class="text-lg font-semibold">Ingreso {{ $ingreso->folio }}</h2>
                    <p id="estado-modal-detalle-ingreso" class="mt-0.5 text-sm text-neutral-600">{{ $ingreso->estado() }} · Revisión {{ $ingreso->revision }}</p>
                </div>
                <button type="button" x-ref="cerrarDetalle" wire:click="$parent.cerrarDetalleIngreso()" autofocus aria-label="Cerrar detalle del ingreso"
                    wire:loading.attr="disabled" wire:target="emitir, adjuntarFirma, archivo, vincularInventario, darDeAlta"
                    class="inline-flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-full text-neutral-600 hover:bg-neutral-100 hover:text-neutral-900 disabled:cursor-not-allowed disabled:opacity-60">
                    <x-icon name="close" class="size-4" />
                </button>
            </header>

            <div x-ref="contenidoDetalle" class="min-h-0 space-y-5 overflow-y-auto overscroll-contain p-4 sm:px-5">
                @include('livewire.taller.ingresos.contenido')
            </div>
        </div>
    </dialog>

    @if ($tipoCatalogo !== '')
        <x-catalogo-rapido-equipo id="catalogo-taller" :tipo="$tipoCatalogo" :categoria="$categoriaCatalogo"
            :opciones="$opcionesCatalogoExistente" :vinculable="$catalogoVinculable" :vincular-existente="$vincularExistente" />
    @endif
</div>
