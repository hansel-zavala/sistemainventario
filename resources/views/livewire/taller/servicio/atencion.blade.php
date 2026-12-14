<div class="rounded-xl border border-line bg-surface">
    @if ($token !== null && $ingreso !== null)
        @include('livewire.taller.servicio.formulario')
        @include('livewire.taller.servicio.catalogo')
    @else
        @if (auth()->user()->can('taller.ingresos.detalle'))
            <a href="{{ route('taller.atencion.ver', ['ingreso' => $ingresoAtencionId, 'etapa' => 'servicio']) }}" class="secondary-button m-4">
                Volver a abrir Servicio
            </a>
        @endif
    @endif
</div>
