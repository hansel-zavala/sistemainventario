@props(['tipo'])

<div aria-hidden="true" @class(['space-y-4 motion-safe:animate-pulse', 'rounded-xl border border-line bg-surface p-5' => $tipo !== 'filas', 'h-full min-h-96' => $tipo === 'grafico'])>
    @if ($tipo !== 'filas')
        <div class="flex items-center gap-3">
            @if ($tipo === 'tarjeta')
                <span class="size-10 rounded-xl bg-accent-soft"></span>
            @endif
            <span class="h-4 w-2/5 rounded-full bg-line"></span>
        </div>
    @endif
    @if ($tipo === 'tarjeta')
        <div class="h-8 w-1/4 rounded-lg bg-accent-soft"></div>
        <div class="h-3 w-4/5 rounded-full bg-line"></div>
        <div class="h-3 w-1/2 rounded-full bg-line"></div>
    @elseif ($tipo === 'grafico')
        <div class="h-4 w-3/5 rounded-full bg-line"></div>
        <div class="h-52 rounded-xl bg-canvas"></div>
        <div class="h-4 w-1/2 rounded-full bg-accent-soft"></div>
    @else
        @for ($fila = 0; $fila < 5; $fila++)
            <div class="flex min-h-14 items-center gap-3">
                <span class="size-10 rounded-xl bg-accent-soft"></span>
                <div class="grow space-y-2">
                    <div class="h-3 w-1/3 rounded-full bg-line"></div>
                    <div class="h-3 w-2/3 rounded-full bg-line"></div>
                </div>
            </div>
        @endfor
    @endif
</div>
