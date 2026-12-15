@props(['resumen', 'titulo', 'posicion'])

<article style="order: {{ $posicion }}" class="flex min-w-0 flex-col rounded-xl border border-line bg-surface p-5 shadow-sm">
    <h3 class="font-semibold text-ink">{{ $titulo }}</h3>
    <p class="mt-1 text-sm text-muted">Equipos activos · Estado actual</p>
    @if ($resumen === null)
        <x-dashboard.error />
    @else
        @php
            $total = $resumen['total'];
            $partes = [
                ['Disponibles', $resumen['disponibles'], 'text-green-700'],
                ['Prestados', $resumen['prestados'], 'text-purple-800'],
                ['Reservados', $resumen['reservados'], 'text-amber-700'],
            ];
            $inicio = 0;
        @endphp
        <div class="relative mx-auto my-4 grid size-40 place-items-center">
            <svg aria-hidden="true" class="absolute inset-0 size-full -rotate-90" viewBox="0 0 120 120" fill="none" stroke="currentColor" stroke-width="13">
                <circle cx="60" cy="60" r="52" class="text-line" />
                @foreach ($partes as [$nombre, $cantidad, $color])
                    @if ($cantidad)
                        @php($porcentaje = 100 * $cantidad / $total)
                        <circle cx="60" cy="60" r="52" pathLength="100" class="{{ $color }}"
                            stroke-dasharray="{{ $porcentaje }} 100" stroke-dashoffset="{{ -$inicio }}" />
                        @php($inicio += $porcentaje)
                    @endif
                @endforeach
            </svg>
            <p class="text-center text-xs text-muted"><strong class="block text-3xl text-ink tabular-nums">{{ number_format($total) }}</strong>Equipos activos</p>
        </div>
        <dl class="mb-5 space-y-2 text-sm">
            @foreach ($partes as [$nombre, $cantidad, $color])
                <div class="flex items-center justify-between gap-2">
                    <dt class="flex items-center gap-2 text-ink"><span class="size-2.5 rounded-full bg-current {{ $color }}"></span>{{ $nombre }}</dt>
                    <dd class="text-muted tabular-nums"><strong class="text-ink">{{ $cantidad }}</strong> · {{ $total ? number_format(100 * $cantidad / $total, 1) : 0 }}%</dd>
                </div>
            @endforeach
        </dl>
    @endif
    @if (auth()->user()->can(['reportes.ver', 'reportes.inventario']))
        <a class="inline-flex min-h-11 items-center text-sm font-semibold text-accent-ink hover:underline" href="{{ route('reportes.generar', ['tipo' => 'inventario.equipos', 'panel' => 'prestados']) }}">Reporte de equipos prestados</a>
    @endif
    <a class="mt-auto inline-flex min-h-11 items-center gap-2 border-t border-line pt-2 text-sm font-semibold text-accent-ink hover:underline" href="{{ route('inventario.equipos') }}">
        Ver equipos <x-icon name="arrow-right" class="size-4" />
    </a>
</article>
