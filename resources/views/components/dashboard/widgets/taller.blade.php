@props(['resumen', 'titulo', 'posicion'])

<article style="order: {{ $posicion }}" class="flex min-w-0 flex-col rounded-xl border border-line bg-surface p-5 shadow-sm">
    <h3 class="font-semibold text-ink">{{ $titulo }}</h3>
    <p class="mt-1 text-sm text-muted">Ingresos emitidos · Estado actual</p>
    @if ($resumen === null)
        <x-dashboard.error />
    @else
        @php
            $total = $resumen['total'] + $resumen['finalizadas'];
            $etapas = [
                ['Sin iniciar', $resumen['sin_iniciar'], 'bg-muted'],
                ['Incompletas', $resumen['total'] - $resumen['sin_iniciar'], 'bg-amber-700'],
                ['Finalizadas', $resumen['finalizadas'], 'bg-green-700'],
            ];
        @endphp
        <p class="mt-5 text-sm text-muted"><strong class="mr-1 text-3xl text-ink tabular-nums">{{ number_format($total) }}</strong> {{ $total === 1 ? 'ingreso' : 'ingresos' }}</p>
        <dl class="my-auto space-y-5 py-6 text-sm">
            @foreach ($etapas as [$nombre, $cantidad, $color])
                @php($porcentaje = $total ? 100 * $cantidad / $total : 0)
                <div class="grid grid-cols-[1fr_auto] gap-2">
                    <dt class="text-ink">{{ $nombre }}</dt>
                    <dd class="text-muted tabular-nums"><strong class="text-ink">{{ $cantidad }}</strong> · {{ number_format($porcentaje, 1) }}%</dd>
                    <dd aria-hidden="true" class="col-span-full h-2 overflow-hidden rounded-full bg-canvas">
                        <div class="h-full rounded-full {{ $color }}" style="width: {{ $porcentaje }}%"></div>
                    </dd>
                </div>
            @endforeach
        </dl>
    @endif
    @if (auth()->user()->can(['reportes.ver', 'reportes.taller', 'taller.ingresos.detalle']))
        <a class="inline-flex min-h-11 items-center text-sm font-semibold text-accent-ink hover:underline" href="{{ route('reportes.generar', ['tipo' => 'taller.ingresos', 'panel' => 'pendientes']) }}">Reporte de atenciones pendientes</a>
    @endif
    <a class="mt-auto inline-flex min-h-11 items-center gap-2 border-t border-line pt-2 text-sm font-semibold text-accent-ink hover:underline" href="{{ route('taller.atencion.index') }}">
        Ver atenciones <x-icon name="arrow-right" class="size-4" />
    </a>
</article>
