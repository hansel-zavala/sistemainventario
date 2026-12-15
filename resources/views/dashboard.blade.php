<x-layouts.app title="Dashboard">
    <div class="space-y-6">
        <x-page-header section="Panel de supervisión" icon="dashboard" :title="$titulo"
            description="Este es el resumen general de tu sistema de inventario.">
            <x-slot:actions>
                <time datetime="{{ $hoy }}" class="inline-flex items-center gap-2 rounded-full border border-line bg-surface px-3.5 py-2 text-sm font-medium text-ink">
                    <x-icon name="calendar" class="size-4 shrink-0 text-accent-ink" />
                    {{ $fecha }}
                </time>
            </x-slot:actions>
        </x-page-header>

        @foreach ($widgets as $clave => $widget)
            @if (in_array($clave, ['inventario', 'seguimiento'], true))
                <section aria-labelledby="titulo-{{ $clave }}" class="space-y-4">
                    <div>
                        <h2 id="titulo-{{ $clave }}" class="text-lg font-semibold text-ink">{{ $widget['nombre'] }}</h2>
                        <p class="text-sm text-muted">{{ $widget['descripcion'] }}</p>
                    </div>
                    <x-dynamic-component :component="$widget['componente']" :datos="$datos"
                        :fuentes="$widget['fuentes']" :puede-ver-bajas="$puedeVerBajas" />
                </section>
            @endif
        @endforeach

        @php
            $historicos = isset($widgets['movimientos']) || isset($widgets['prestamos']);
            $actuales = array_intersect_key($widgets, array_flip(['disponibilidad', 'taller']));
        @endphp
        @if ($historicos || $actuales)
            <section aria-labelledby="actividad-sistema" class="space-y-4">
                <div>
                    <h2 id="actividad-sistema" class="text-lg font-semibold text-ink">Actividad del sistema</h2>
                    <p class="text-sm text-muted">Resumen de las operaciones realizadas.</p>
                </div>
                <div @class(['grid gap-4', 'xl:grid-cols-3' => $historicos && $actuales, 'md:grid-cols-2' => ! $historicos])>
                    @if ($historicos)
                        <livewire:dashboard.actividad />
                    @endif
                    @foreach ($actuales as $clave => $widget)
                        <x-dynamic-component :component="$widget['componente']" :resumen="$datos[$widget['fuentes'][0]]"
                            :titulo="$widget['nombre']" />
                    @endforeach
                </div>
            </section>
        @endif

        @canany(['catalogos.categorias.ver', 'catalogos.tipos-equipo.ver', 'usuarios.ver'])
            <nav aria-label="Accesos rápidos" class="flex flex-wrap items-center gap-3 border-t border-line pt-5">
                <h2 class="mr-2 text-base font-semibold text-ink">Accesos rápidos</h2>
                @can('catalogos.categorias.ver')
                    <a class="secondary-button" href="{{ route('catalogos.categorias') }}"><x-icon name="tag" class="size-4" /> Categorías</a>
                @endcan
                @can('catalogos.tipos-equipo.ver')
                    <a class="secondary-button" href="{{ route('catalogos.tipos-equipo') }}"><x-icon name="monitor" class="size-4" /> Tipos de equipo</a>
                @endcan
                @can('usuarios.ver')
                    <a class="secondary-button" href="{{ route('administracion.usuarios') }}"><x-icon name="users" class="size-4" /> Usuarios</a>
                @endcan
            </nav>
        @endcanany
    </div>
</x-layouts.app>
