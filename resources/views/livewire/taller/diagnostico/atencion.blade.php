<div class="rounded-xl border border-line bg-surface p-4 sm:p-6">
    @if ($servicio !== null)
        @include('livewire.taller.diagnostico.formulario')
    @else
        <a href="{{ route('taller.atencion.index') }}" class="secondary-button">Volver a atenciones</a>
    @endif
</div>
