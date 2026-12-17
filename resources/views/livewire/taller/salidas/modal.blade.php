<dialog wire:key="{{ $paseEditando ? 'editar-pase-'.$paseEditando->id : 'nuevo-pase-'.$servicio->id }}" wire:ignore.self x-data="formWithDiscard(() => [$wire.fechaSalida, $wire.destino, $wire.responsable, $wire.tecnicoId, $wire.justificacion])"
    x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarPase.click()" aria-labelledby="titulo-pase"
    class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-[43rem] overflow-y-auto rounded-2xl border border-line bg-surface p-4 text-ink shadow-xl backdrop:bg-overlay sm:px-5">
    @include('livewire.taller.salidas.formulario')
</dialog>
