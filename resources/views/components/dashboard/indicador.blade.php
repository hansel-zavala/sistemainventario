@props(['titulo', 'icono', 'valor', 'unidad' => null, 'url' => null, 'tono' => 'accent'])

<article @class([
    'group relative flex min-w-0 flex-col gap-3 rounded-xl border border-line bg-surface p-4 shadow-sm motion-safe:transition-colors motion-safe:duration-200 sm:p-5',
    'hover:border-accent' => $url,
])>
    <div class="flex items-center gap-3">
        <span @class([
            'grid size-10 shrink-0 place-items-center rounded-xl',
            'bg-accent-soft text-accent-ink' => $tono === 'accent',
            'bg-purple-100 text-purple-800' => $tono === 'prestamo',
            'bg-amber-100 text-amber-800' => $tono === 'alerta',
        ])>
            <x-icon :name="$icono" class="size-5" />
        </span>
        <h3 class="grow text-sm font-semibold text-ink">
            @if ($url)
                <a href="{{ $url }}" class="after:absolute after:inset-0 after:rounded-xl hover:text-accent-ink">{{ $titulo }}</a>
            @else
                {{ $titulo }}
            @endif
        </h3>
        @if ($url)
            <x-icon name="arrow-right" class="size-4 shrink-0 text-muted group-hover:text-accent-ink motion-safe:transition-transform motion-safe:group-hover:translate-x-0.5" />
        @endif
    </div>
    @if ($valor === null)
        <p class="text-sm text-muted">Información no disponible</p>
    @else
        <p class="flex flex-wrap items-baseline gap-x-2">
            <span class="text-3xl font-bold tracking-tight text-ink tabular-nums">{{ number_format($valor) }}</span>
            @if ($unidad)
                <span class="text-sm text-muted">{{ $unidad }}</span>
            @endif
        </p>
        <div class="mt-auto space-y-1 border-t border-line pt-3 text-sm text-muted tabular-nums">{{ $slot }}</div>
    @endif
</article>
