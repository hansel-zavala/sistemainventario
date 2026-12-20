<div class="space-y-6">
    <x-page-header section="Seguimiento y control" title="Reportes" icon="chart-column"
        description="Genera y consulta informes de las operaciones del sistema.">
        <x-slot:actions>
            <a class="secondary-button rounded-full" href="{{ route(auth()->user()->puedeAdministrarSistema() ? 'administracion.configuracion.preferencias-reportes' : 'reportes.preferencias') }}">Preferencias</a>
            @can('reportes.historial')
                <a class="secondary-button rounded-full" href="{{ route('reportes.historial') }}"><x-icon name="history" /> Historial de reportes</a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if ($recientes->isNotEmpty())
        <section class="space-y-3" aria-label="Reportes recientes">
            <h2 class="font-semibold text-ink">Reportes recientes</h2>
            <div class="grid gap-3 lg:grid-cols-3">
                @foreach ($recientes as $item)
                    <article wire:key="reciente-{{ $item->id }}" class="space-y-2 rounded-xl border border-line bg-surface p-4 text-sm">
                        <h3 class="font-semibold text-ink">{{ $disponibles[$item->report_type]->nombre }}</h3>
                        <p class="text-muted">{{ strtoupper($item->extension()) }} · {{ $item->generated_at->format('d/m/Y H:i') }} · {{ $item->author }}</p>
                        <div class="flex flex-wrap gap-x-4 gap-y-2 font-semibold text-accent-ink">
                            <a class="hover:underline" href="{{ route('reportes.historial',['detalle'=>$item->id]) }}">Ver parámetros</a>
                            <a class="hover:underline" href="{{ route('reportes.generar',[$item->report_type,'repetir'=>$item->id]) }}">Generar de nuevo</a>
                            @if ($historial->descargable($item,$disponibles[$item->report_type],auth()->user()))
                                <a href="{{ route('reportes.original',$item->id) }}" x-data="reportDownload"
                                    x-on:click.prevent="download($el.href)" :aria-disabled="busy" :aria-busy="busy">Descargar original</a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    <section class="rounded-xl border border-line bg-surface p-4 shadow-sm sm:p-5" aria-label="Catálogo de reportes">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="flex items-center gap-3 text-base font-semibold text-ink">
                Reportes disponibles
                <span class="rounded-full bg-accent-soft px-3 py-1 text-sm text-accent-ink">{{ $total }}</span>
            </h2>
            @if ($total)
                <label class="relative w-full sm:max-w-sm">
                    <span class="sr-only">Buscar un reporte</span>
                    <x-icon name="search" class="pointer-events-none absolute top-3 left-3 text-muted" />
                    <input type="search" wire:model.live.debounce.300ms="buscar" maxlength="200" placeholder="Buscar un reporte..."
                        class="min-h-11 w-full rounded-lg border border-field-border bg-field pr-3 pl-10 text-sm text-ink">
                </label>
            @endif
        </div>
        @if ($total)
            <div class="mt-4 flex flex-wrap gap-2" role="group" aria-label="Categorías">
                @foreach (['' => ['Todos', 'catalog'], 'favoritos'=>['Favoritos','star']] + $categorias as $clave => [$nombre, $icono])
                    <button type="button" wire:key="categoria-{{ $clave }}" wire:click="$set('categoria', '{{ $clave }}')"
                        aria-pressed="{{ $categoria === $clave ? 'true' : 'false' }}"
                        class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full border border-line px-4 text-sm font-semibold text-ink transition-colors hover:bg-canvas aria-pressed:border-accent aria-pressed:bg-accent aria-pressed:text-on-accent">
                        <x-icon :name="$icono" class="size-4" /> {{ $nombre }}
                    </button>
                @endforeach
            </div>
        @endif
        @if (! $reportes)
            <div role="status" class="mt-5 flex flex-col items-center gap-2 border-t border-line px-3 py-12 text-center">
                <span class="mb-2 rounded-2xl bg-accent-soft p-4 text-accent-ink">
                    <x-icon :name="$total ? 'search' : 'chart-column'" class="size-8" />
                </span>
                <h3 class="font-semibold text-ink">{{ $total ? 'No se encontraron reportes.' : 'No hay reportes disponibles' }}</h3>
                <p class="text-sm text-muted">{{ $total ? 'Intenta realizar otra búsqueda o cambiar la categoría.' : 'Aquí aparecerán los reportes habilitados para tu cuenta.' }}</p>
                @if ($total)
                    <button type="button" wire:click="limpiar" class="secondary-button mt-2 rounded-full">Limpiar filtros</button>
                @endif
            </div>
        @endif
    </section>

    <span wire:loading role="status" class="text-sm text-muted">Buscando reportes…</span>
    @if ($reportes)
        <div class="space-y-6" aria-live="polite">
            @foreach (collect($reportes)->groupBy('categoria') as $clave => $grupo)
                <div wire:key="grupo-{{ $clave }}" class="space-y-4">
                    @if ($categoria === '')
                        <div class="flex items-center justify-between gap-3">
                            <h2 class="flex items-center gap-2 text-base font-semibold text-ink">
                                <x-icon :name="$categorias[$clave][1]" class="size-5 shrink-0 text-accent" />
                                {{ $categorias[$clave][2] }}
                            </h2>
                            <span class="shrink-0 text-sm text-muted">{{ $grupo->count() }} {{ $grupo->count() === 1 ? 'reporte' : 'reportes' }}</span>
                        </div>
                    @endif
                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        @foreach ($grupo as $reporte)
                            <x-reportes.tarjeta :reporte="$reporte" :favorito="isset($favoritos[$reporte->clave])" wire:key="reporte-{{ $reporte->clave }}" />
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
