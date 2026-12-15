@props(['titulo', 'alertas', 'puedeVerBajas'])

<section aria-labelledby="alertas" class="min-w-0 rounded-xl border border-line bg-surface p-5 shadow-sm">
    <h2 id="alertas" class="text-lg font-semibold text-ink">{{ $titulo }}</h2>
    @if ($alertas === null)
        <p class="mt-4 text-sm text-muted">Información no disponible</p>
    @elseif (! $alertas)
        <div class="grid min-h-48 place-content-center justify-items-center gap-2 text-center">
            <x-icon name="shield" class="size-8 text-green-700" />
            <p class="font-semibold text-ink">Todo está al día.</p>
            <p class="text-sm text-muted">No se encontraron situaciones que requieran atención.</p>
        </div>
    @else
        <ul class="mt-2 divide-y divide-line">
            @foreach (array_slice($alertas, 0, 5) as [$nivel, $nombre, $descripcion, $url])
                <li>
                    <a href="{{ $url }}" class="group flex min-h-14 items-center gap-3 rounded-lg py-3 text-sm hover:bg-canvas">
                        <span @class(['grid size-9 shrink-0 place-items-center rounded-xl', 'bg-red-100 text-red-800' => $nivel === 0, 'bg-amber-100 text-amber-800' => $nivel === 1, 'bg-accent-soft text-accent-ink' => $nivel === 2])>
                            <x-icon :name="$nivel === 2 ? 'clock' : 'alert-triangle'" />
                            <span class="sr-only">{{ ['Crítica', 'Advertencia', 'Seguimiento'][$nivel] }}</span>
                        </span>
                        <span class="min-w-0 grow wrap-anywhere text-muted">
                            <strong class="block font-semibold text-ink">{{ $nombre }}</strong>
                            {{ $descripcion }}
                        </span>
                        <x-icon name="arrow-right" class="size-4 text-muted group-hover:text-accent-ink" />
                    </a>
                </li>
            @endforeach
        </ul>
        @if (count($alertas) > 5)
            <details class="border-t border-line text-sm">
                <summary class="cursor-pointer py-3 font-semibold text-accent-ink">Más alertas y módulos</summary>
                @foreach (array_slice($alertas, 5) as [$nivel, $nombre, $descripcion, $url])
                    <a href="{{ $url }}" class="block py-2 text-ink hover:underline">{{ $nombre }} · {{ $descripcion }}</a>
                @endforeach
            </details>
        @endif
        @if ($puedeVerBajas && array_intersect(array_column($alertas, 3), [route('inventario.insumos'), route('inventario.herramientas'), route('inventario.tintas')]))
            <a href="{{ route('reportes.generar', 'inventario.existencias-bajas') }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-accent-ink hover:underline">Ver todas las existencias bajas</a>
        @endif
    @endif
</section>
