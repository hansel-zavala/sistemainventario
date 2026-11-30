<div class="space-y-6">
    <header>
        <a href="{{ route('taller.ingresos.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-muted hover:text-accent">
            <x-icon name="chevron" class="size-4 rotate-180" />
            Volver a ingresos
        </a>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold text-ink">{{ $ingreso?->emitido() ? 'Ingreso '.$ingreso->folio : 'Ingreso de equipo al taller' }}</h1>
            @if ($ingreso)
                <p class="rounded-full border border-line bg-surface px-3 py-1 text-sm font-medium text-ink">
                    {{ $ingreso->estado() }}@if ($ingreso->emitido()) · Revisión {{ $ingreso->revision }} @endif
                </p>
            @endif
        </div>
        @unless ($ingreso?->emitido())
            <p class="mt-1 text-sm text-muted">Registra la recepción y las condiciones del equipo para iniciar su atención técnica.</p>
        @endunless
    </header>

    @include('livewire.taller.ingresos.contenido')

    @if ($tipoCatalogo !== '')
        <x-catalogo-rapido-equipo id="catalogo-taller" :tipo="$tipoCatalogo" :categoria="$categoriaCatalogo"
            :opciones="$opcionesCatalogoExistente" :vinculable="$catalogoVinculable" :vincular-existente="$vincularExistente" />
    @endif
</div>
