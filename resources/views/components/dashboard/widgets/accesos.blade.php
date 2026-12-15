@props(['widget'])

<nav aria-labelledby="accesos" class="min-w-0 rounded-xl border border-line bg-surface p-5 shadow-sm">
    <h2 id="accesos" class="text-lg font-semibold text-ink">{{ $widget['nombre'] }}</h2>
    <p class="text-sm text-muted">{{ $widget['descripcion'] }}</p>
    @foreach (array_chunk($widget['fuentes'], config('dashboard.limite_accesos')) as $grupo)
        @if (! $loop->first)
            <details class="mt-3">
                <summary class="cursor-pointer py-2 text-sm font-semibold text-accent-ink">Más acciones</summary>
        @endif
        <div class="mt-4 grid gap-3 sm:grid-cols-2">
            @foreach ($grupo as $accion)
                @php([$nombre, $icono, $ruta, $parametros] = config('dashboard.acciones.'.$accion))
                <a href="{{ route($ruta, $parametros) }}" class="group flex min-h-16 items-center gap-3 rounded-xl border border-line p-3 text-sm font-semibold text-ink transition-colors hover:border-accent hover:bg-accent-soft">
                    <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-accent-soft text-accent-ink group-hover:bg-accent group-hover:text-on-accent">
                        <x-icon :name="$icono" />
                    </span>
                    {{ $nombre }}
                </a>
            @endforeach
        </div>
        @if (! $loop->first)
            </details>
        @endif
    @endforeach
</nav>
