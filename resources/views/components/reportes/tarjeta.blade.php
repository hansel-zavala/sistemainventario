@props(['reporte'])

<article {{ $attributes->class('flex flex-col items-start gap-3 rounded-xl border border-line bg-surface p-5 shadow-sm transition-colors hover:border-accent') }}>
    <span class="rounded-xl bg-accent-soft p-3 text-accent-ink"><x-icon :name="$reporte->icono" class="size-6" /></span>
    <h3 class="font-semibold text-ink">{{ $reporte->nombre }}</h3>
    <p class="flex-1 text-sm text-muted">{{ $reporte->descripcion }}</p>
    <div class="flex w-full flex-wrap items-center gap-2">
        @foreach ($reporte->formatos as $formato)
            @can('reportes.'.$formato)
                <span wire:key="{{ $reporte->clave }}-{{ $formato }}" class="rounded-full bg-canvas px-3 py-1 text-xs font-semibold text-muted">{{ $formato === 'excel' ? 'XLSX' : 'PDF' }}</span>
            @endcan
        @endforeach
        <a href="{{ route('reportes.generar', $reporte->clave) }}" class="primary-button ml-auto rounded-full">
            Generar<span class="sr-only"> {{ $reporte->nombre }}</span>
        </a>
    </div>
</article>
