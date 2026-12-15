<div class="contents">
    <x-dashboard.encabezado id="actividad-sistema" titulo="Actividad del sistema"
        descripcion="Resumen de las operaciones realizadas." icono="chart-column">
        <span wire:loading.delay role="status">Actualizando…</span>
        <div class="sm:text-right">
            <label for="periodo-historico" class="block font-medium text-ink">Período de los gráficos históricos</label>
            <p id="fechas-historicas" aria-live="polite" class="tabular-nums">{{ date('d/m/Y', strtotime($desde)) }} – {{ date('d/m/Y', strtotime($hasta)) }}</p>
        </div>
        <select id="periodo-historico" aria-describedby="fechas-historicas" wire:model.live="periodo"
            class="min-h-11 w-full rounded-full border border-line bg-surface py-2 pr-9 pl-4 font-medium text-ink sm:w-auto">
            @foreach ($periodos as $valor => $nombre)
                <option value="{{ $valor }}">{{ $nombre }}</option>
            @endforeach
        </select>
    </x-dashboard.encabezado>
    @foreach ($graficos as $clave => $widget)
        <div wire:key="historico-{{ $clave }}" style="order: {{ $widget['posicion'] }}"
            @class(['min-w-0', 'xl:col-span-2' => $conActuales && $widget['ancho'] === 'amplio'])>
            <x-dynamic-component :component="$widget['componente']" :titulo="$widget['nombre']" :clave="$clave" :tipo-grafico="$tipoGrafico"
                :valores="$series[$clave]" :etiquetas="$etiquetas" :reportes="$reportes" :desde="$desde" :hasta="$hasta" />
        </div>
    @endforeach
</div>
