@props(['reporte', 'favorito'=>false])

<article {{ $attributes->class('flex flex-col items-start gap-3 rounded-xl border border-line bg-surface p-5 shadow-sm transition-colors hover:border-accent') }}>
    <div class="flex w-full items-center justify-between">
        <span class="rounded-xl bg-accent-soft p-3 text-accent-ink"><x-icon :name="$reporte->icono" class="size-6" /></span>
        <button type="button" wire:click="favorito('{{ $reporte->clave }}')" wire:loading.attr="disabled"
            aria-label="Favorito · {{ $reporte->nombre }}" aria-pressed="{{ $favorito?'true':'false' }}"
            class="grid size-11 cursor-pointer place-items-center rounded-full text-muted hover:bg-canvas aria-pressed:bg-accent-soft aria-pressed:text-accent-ink">
            <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" fill="{{ $favorito?'currentColor':'none' }}"><path stroke-linejoin="round" d="m12 2 3 6.5 7 1-5 5 1.2 7L12 18l-6.2 3.5L7 14.5l-5-5 7-1Z"/></svg>
        </button>
    </div>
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
