<x-layouts.app title="Dashboard">
    <div class="space-y-6" x-data="{ actualizando: false }"
        x-on:pageshow.window="if ($event.persisted) { actualizando = true; window.location.reload() }"
        x-on:click="if ($event.target.closest('[data-actualizar]') && !$event.ctrlKey && !$event.metaKey && !$event.shiftKey) actualizando = true">
        <x-page-header section="Panel de supervisión" icon="dashboard" :title="$titulo"
            description="Este es el resumen general de tu sistema de inventario.">
            <x-slot:actions>
                <time datetime="{{ $hoy }}" class="inline-flex items-center gap-2 rounded-full border border-line bg-surface px-3.5 py-2 text-sm font-medium text-ink">
                    <x-icon name="calendar" class="size-4 shrink-0 text-accent-ink" />
                    {{ $fecha }}
                </time>
                @unless (isset($widgets['inventario']))
                    <x-dashboard.actualizar :actualizado="$actualizado" />
                @endunless
            </x-slot:actions>
        </x-page-header>

        <div x-cloak x-show="actualizando" role="status" class="space-y-6">
            <span class="sr-only">Actualizando el panel…</span>
            @foreach (['inventario', 'seguimiento'] as $grupo)
                @isset($widgets[$grupo])
                    <div @class(['grid gap-4', 'sm:grid-cols-2 xl:grid-cols-4' => $grupo === 'inventario', 'md:grid-cols-3' => $grupo === 'seguimiento'])>
                        @foreach ($widgets[$grupo]['fuentes'] as $fuente)
                            @if ($grupo === 'inventario' || in_array($fuente, ['prestamos', 'taller'], true))
                                <x-dashboard.esqueleto tipo="tarjeta" />
                            @endif
                        @endforeach
                        @if ($grupo === 'seguimiento' && array_key_exists('bajas', $datos))
                            <x-dashboard.esqueleto tipo="tarjeta" />
                        @endif
                    </div>
                @endisset
            @endforeach
            @isset($widgets['alertas'])
                <x-dashboard.esqueleto tipo="alertas" />
            @endisset
        </div>
        <div x-show="!actualizando" class="grid min-w-0 grid-cols-1 gap-6 xl:grid-cols-2">
            @foreach ($secciones as $clave)
                @php($widget = $widgets[$clave] ?? null)
                @if (in_array($clave, ['inventario', 'seguimiento'], true))
                    <section aria-labelledby="titulo-{{ $clave }}" class="col-span-full min-w-0 space-y-4">
                        <x-dashboard.encabezado id="titulo-{{ $clave }}" :titulo="$widget['nombre']"
                            :descripcion="$widget['descripcion']" :icono="$widget['icono']">
                            @if ($clave === 'inventario')
                                <x-dashboard.actualizar :actualizado="$actualizado" />
                            @elseif (in_array('prestamos', $widget['fuentes'], true) && auth()->user()->can(['reportes.ver', 'reportes.movimientos']))
                                @if ($datos['prestamos']['parciales'] ?? 0)
                                    <a class="inline-flex min-h-11 items-center font-semibold text-accent-ink hover:underline"
                                        href="{{ route('reportes.generar', ['tipo' => 'movimientos.prestamos', 'panel' => 'parciales']) }}">Ver préstamos con devolución parcial</a>
                                @endif
                                <a class="secondary-button rounded-full text-accent-ink hover:bg-accent-soft"
                                    href="{{ route('reportes.generar', ['tipo' => 'movimientos.prestamos', 'panel' => 'activos']) }}">
                                    <x-icon name="chart-column" class="size-4" /> Reporte de préstamos activos
                                </a>
                            @endif
                        </x-dashboard.encabezado>
                        <x-dynamic-component :component="$widget['componente']" :datos="$datos"
                            :fuentes="$widget['fuentes']" :puede-ver-bajas="$puedeVerBajas" />
                    </section>
                @elseif ($clave === 'graficos')
                    <section aria-labelledby="actividad-sistema"
                        @class(['col-span-full grid min-w-0 grid-cols-1 gap-4', 'xl:grid-cols-3' => $historicos && $actuales, 'md:grid-cols-2' => ! $historicos && count($actuales) > 1])>
                        @if ($historicos)
                            <livewire:dashboard.actividad lazy />
                        @else
                            <x-dashboard.encabezado id="actividad-sistema" titulo="Actividad del sistema"
                                descripcion="Resumen de las operaciones realizadas." icono="chart-column" />
                        @endif
                        @foreach ($actuales as $grafico)
                            <x-dynamic-component :component="$grafico['componente']" :resumen="$datos[$grafico['fuentes'][0]]"
                                :titulo="$grafico['nombre']" :posicion="$grafico['posicion']" />
                        @endforeach
                    </section>
                @elseif ($clave === 'alertas')
                    <x-dynamic-component :component="$widget['componente']" :titulo="$widget['nombre']" :alertas="$alertas" :puede-ver-bajas="$puedeVerBajas" />
                @elseif ($clave === 'accesos')
                    <x-dynamic-component :component="$widget['componente']" :widget="$widget" />
                @elseif ($clave === 'actividad')
                    <livewire:dashboard.recientes lazy />
                @elseif ($clave === 'administracion')
                    <x-dynamic-component :component="$widget['componente']" :titulo="$widget['nombre']" :resumen="$administracion" />
                @endif
            @endforeach
        </div>
    </div>
</x-layouts.app>
