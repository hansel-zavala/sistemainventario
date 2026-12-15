@props(['titulo', 'clave', 'valores', 'etiquetas', 'reportes', 'desde', 'hasta'])

@php
    $movimientos = $clave === 'movimientos';
    $leyenda = $movimientos
        ? ['entrada' => ['Entradas', 'text-green-700', 'movimientos.entradas'], 'salida' => ['Salidas', 'text-red-700', 'movimientos.salidas']]
        : ['prestamo' => ['Préstamos', 'text-purple-800', 'movimientos.prestamos'], 'devolucion' => ['Devoluciones', 'text-teal-800', 'movimientos.devoluciones']];
    $totales = array_map('array_sum', $valores ?? []);
    $barras = $movimientos && config('dashboard.grafico_movimientos') === 'barras';
@endphp

<article x-data="{ barras: @js($barras) }" class="flex h-full min-w-0 flex-col gap-4 rounded-xl border border-line bg-surface p-4 shadow-sm sm:p-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h3 class="font-semibold text-ink">{{ $titulo }}</h3>
            <p class="mt-1 text-sm text-muted">{{ $movimientos ? 'Operaciones por fecha de movimiento' : 'Préstamos registrados y devoluciones totales o parciales' }}</p>
        </div>
        @if ($movimientos && array_sum($totales))
            <div role="group" aria-label="Tipo de gráfico" class="inline-flex rounded-full border border-line bg-canvas p-1 text-sm font-medium">
                @foreach (['Barras' => 'barras', 'Líneas' => '!barras'] as $texto => $activo)
                    <button type="button" x-on:click="barras = {{ $texto === 'Barras' ? 'true' : 'false' }}"
                        x-bind:aria-pressed="({{ $activo }}).toString()" class="min-h-9 cursor-pointer rounded-full px-3 text-muted aria-pressed:bg-surface aria-pressed:text-accent-ink aria-pressed:shadow-sm">{{ $texto }}</button>
                @endforeach
            </div>
        @endif
    </div>
    @if ($valores === null)
        <div class="my-auto py-8 text-center text-sm text-muted">
            <p>Información no disponible</p>
            <button type="button" class="secondary-button mt-3" wire:click="$refresh">Reintentar</button>
        </div>
    @else
        <div class="flex flex-wrap gap-x-6 gap-y-2 text-sm text-muted">
            @foreach ($leyenda as $tipo => [$nombre, $color])
                <span class="inline-flex items-center gap-2">
                    <span class="size-2.5 bg-current {{ $color }} {{ $loop->first ? 'rounded-full' : 'rounded-xs' }}"></span>
                    {{ $nombre }} <strong class="text-ink tabular-nums">{{ number_format($totales[$tipo]) }}</strong>
                </span>
            @endforeach
            @if ($movimientos)
                <span>Entradas y salidas <strong class="ml-1 text-ink tabular-nums">{{ number_format(array_sum($totales)) }}</strong></span>
            @endif
        </div>
        @if (array_sum($totales))
            <x-dashboard.trazado :valores="$valores" :leyenda="$leyenda" :etiquetas="$etiquetas" />
            <details class="text-sm text-muted">
                <summary class="w-fit cursor-pointer font-medium hover:text-accent-ink">Ver datos del gráfico</summary>
                <div class="mt-2 max-h-56 overflow-auto">
                    <table class="w-full text-right tabular-nums">
                        <caption class="sr-only">{{ $titulo }}</caption>
                        <thead><tr><th scope="col" class="text-left">Fecha</th>
                            @foreach ($leyenda as [$nombre])
                                <th scope="col">{{ $nombre }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                            @foreach ($etiquetas as $indice => $etiqueta)
                                <tr class="border-t border-line">
                                    <th scope="row" class="py-1 text-left font-medium">{{ $etiqueta }}</th>
                                    @foreach ($valores as $serie)
                                        <td>{{ $serie[$indice] }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @else
            <div class="my-auto grid min-h-44 place-content-center justify-items-center gap-1 text-center text-sm text-muted">
                <x-icon name="chart-column" class="mb-2 size-7" />
                <p class="font-semibold text-ink">Sin movimientos registrados</p>
                <p>No existen operaciones durante el período seleccionado.</p>
            </div>
        @endif
        @if ($reportes)
            <div class="mt-auto flex flex-wrap items-center gap-x-4 border-t border-line pt-1 text-sm">
                <span class="text-muted">Ver reporte detallado</span>
                @foreach ($leyenda as [$nombre, , $reporte])
                    <a class="inline-flex min-h-11 items-center gap-1 font-semibold text-accent-ink hover:underline"
                        href="{{ route('reportes.generar', ['tipo' => $reporte, 'desde' => $desde, 'hasta' => $hasta]) }}">
                        {{ $nombre }} <x-icon name="arrow-right" class="size-4" />
                    </a>
                @endforeach
            </div>
        @endif
    @endif
</article>
