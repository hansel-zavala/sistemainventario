@props(['valores', 'leyenda', 'etiquetas'])

@php
    $cantidad = count($etiquetas);
    $maximo = max(array_map('max', $valores));
    $divisiones = min(4, $maximo);
    $paso = (int) ceil($maximo / $divisiones);
    $techo = $paso * $divisiones;
    $ancho = 100 / $cantidad;
    $salto = (int) ceil($cantidad / 6);
@endphp

<div aria-hidden="true" class="relative mt-3 mr-5 mb-7 ml-10 min-h-44 grow text-xs text-muted tabular-nums">
    @for ($i = 0; $i <= $divisiones; $i++)
        <div class="absolute inset-x-0 border-t border-line" style="bottom: {{ $i * 100 / $divisiones }}%">
            <span class="absolute right-full mr-2 -translate-y-1/2">{{ $i * $paso }}</span>
        </div>
    @endfor
    @foreach ($leyenda as $tipo => [$nombre, $color])
        @php
            $primera = $loop->first;
            $puntos = [];
            foreach ($valores[$tipo] as $indice => $valor) {
                $puntos[] = (($indice + 0.5) * $ancho).','.(100 - 100 * $valor / $techo);
            }
        @endphp
        <div x-cloak class="absolute inset-0 {{ $color }}">
            <svg x-show="!barras" class="absolute inset-0 size-full overflow-visible" viewBox="0 0 100 100" preserveAspectRatio="none">
                <polyline points="{{ implode(' ', $puntos) }}" fill="none" stroke="currentColor" stroke-width="2.5"
                    stroke-linejoin="round" vector-effect="non-scaling-stroke" stroke-dasharray="{{ $primera ? 'none' : '6 4' }}" />
            </svg>
            @foreach ($valores[$tipo] as $indice => $valor)
                <div class="absolute inset-y-0"
                    style="left: {{ ($indice + 0.5) * $ancho }}%; width: {{ $ancho }}%; transform: translateX(-50%)">
                    <div x-show="barras" class="absolute bottom-0 w-[34%] max-w-8 rounded-t-sm bg-current {{ $primera ? 'right-[52%]' : 'left-[52%]' }}"
                        style="height: {{ $valor * 100 / $techo }}%"></div>
                    <span x-show="!barras" class="absolute left-1/2 -translate-x-1/2 translate-y-1/2 bg-current {{ $primera ? 'size-2.5 rounded-full' : 'size-1.5' }}"
                        style="bottom: {{ $valor * 100 / $techo }}%"></span>
                </div>
            @endforeach
        </div>
    @endforeach
    @foreach ($etiquetas as $indice => $etiqueta)
        <div class="absolute inset-y-0 hover:bg-muted/10" style="left: {{ $indice * $ancho }}%; width: {{ $ancho }}%"
            title="{{ $etiqueta }} · @foreach ($leyenda as $tipo => [$nombre]){{ $nombre }}: {{ $valores[$tipo][$indice] }} @endforeach">
            @if ($indice % $salto === 0)
                <span class="absolute top-full left-1/2 mt-2 -translate-x-1/2 whitespace-nowrap {{ $indice % (2 * $salto) ? 'hidden sm:block' : '' }}">{{ $etiqueta }}</span>
            @endif
        </div>
    @endforeach
</div>
