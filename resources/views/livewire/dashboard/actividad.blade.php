<div class="contents">
    <div class="col-span-full flex flex-wrap items-center justify-between gap-3">
        <div class="text-sm text-muted">
            <p class="font-medium text-ink">Período de los gráficos históricos</p>
            <p aria-live="polite">{{ date('d/m/Y', strtotime($desde)) }} – {{ date('d/m/Y', strtotime($hasta)) }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <span wire:loading role="status" class="text-sm text-muted">Actualizando…</span>
            <label>
                <span class="sr-only">Período de los gráficos históricos</span>
                <select wire:model.live="periodo" class="min-h-11 max-w-full rounded-full border border-line bg-surface py-2 pr-9 pl-4 text-sm font-medium text-ink">
                    @foreach ($periodos as $valor => $nombre)
                        <option value="{{ $valor }}">{{ $nombre }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </div>
    @foreach ($graficos as $clave => $widget)
        <div wire:key="historico-{{ $clave }}" wire:loading.class="opacity-60"
            @class(['min-w-0', 'xl:col-span-2' => $conActuales, 'xl:order-1' => $clave === 'movimientos', 'xl:order-3' => $clave === 'prestamos'])>
            <x-dynamic-component :component="$widget['componente']" :titulo="$widget['nombre']" :clave="$clave"
                :valores="$series[$clave]" :etiquetas="$etiquetas" :reportes="$reportes" :desde="$desde" :hasta="$hasta" />
        </div>
    @endforeach
</div>
