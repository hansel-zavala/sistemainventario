@php($editando = $datosOriginales !== [])

<dialog wire:key="formulario-diagnostico-{{ $servicio->id }}-{{ (int) $editando }}" wire:ignore.self x-data="formWithDiscard(() => [$wire.descripcionFallo, $wire.fecha, $wire.tecnicoId])"
    x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarDiagnostico.click()" aria-labelledby="titulo-diagnostico"
    class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-[43rem] overflow-y-auto rounded-2xl border border-line bg-surface p-4 text-ink shadow-xl backdrop:bg-overlay sm:px-5">
    @include('livewire.taller.diagnostico.formulario')
</dialog>
