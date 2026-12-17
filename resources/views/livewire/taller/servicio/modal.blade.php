<dialog wire:key="modal-servicio-{{ $token }}" wire:ignore.self x-data="formWithDiscard(() => [$wire.datos, $wire.tecnicoId, $wire.equipoInventario])"
    x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarServicio.click()" aria-labelledby="titulo-servicio"
    class="m-auto max-h-none w-[calc(100%-1.5rem)] max-w-3xl overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-xl backdrop:bg-overlay sm:w-[calc(100%-2rem)]">
    @include('livewire.taller.servicio.formulario')
</dialog>

@include('livewire.taller.servicio.catalogo')
