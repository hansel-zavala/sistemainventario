@props(['grupos','titulo','grafico'])
@php($total=array_sum($grupos))
<section class="space-y-4 rounded-xl border border-line bg-surface p-5 shadow-sm">
    <h3 class="font-semibold text-ink">Registros por {{ $titulo }}</h3>
    <div class="max-h-80 space-y-3 overflow-auto pr-2">
        @foreach ($grupos as $etiqueta=>$cantidad)
            <div class="space-y-1.5">
                <div class="flex justify-between gap-4 text-sm">
                    <span class="wrap-anywhere text-ink">{{ $etiqueta }}</span>
                    <span class="shrink-0 font-medium tabular-nums text-muted">{{ $cantidad }} · {{ number_format(100*$cantidad/$total,1) }}%</span>
                </div>
                @if ($grafico)
                    <div aria-hidden="true" class="h-2 overflow-hidden rounded-full bg-canvas">
                        <div class="h-full rounded-full bg-accent" style="width:{{ 100*$cantidad/$total }}%"></div>
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</section>
