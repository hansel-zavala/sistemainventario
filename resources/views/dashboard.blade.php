<x-layouts.app title="Dashboard">

    <div class="space-y-6">

        <x-page-header title="Dashboard" section="Inicio" icon="dashboard"
            :description="'Bienvenido al sistema, '.auth()->user()->name.'.'" />

        @canany(['catalogos.categorias.ver', 'catalogos.tipos-equipo.ver', 'usuarios.ver'])
        {{-- Accesos rápidos --}}
        <div>
            <h2 class="mb-4 text-lg font-semibold text-ink">
                Accesos rápidos
            </h2>

            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">

                {{-- Categorías --}}
                @if (auth()->user()->can('catalogos.categorias.ver'))
                <a
                    href="{{ route('catalogos.categorias') }}"
                    class="group block rounded-xl bg-surface p-6 shadow-sm transition hover:shadow-md"
                >
                    <div class="flex items-center justify-between">
                        <div class="rounded-lg bg-accent-soft p-3 text-accent-ink group-hover:bg-accent group-hover:text-on-accent transition">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                            </svg>
                        </div>
                        <span class="text-sm font-medium text-accent-ink group-hover:translate-x-1 transition-transform inline-flex items-center">
                            Ir &rarr;
                        </span>
                    </div>

                    <h3 class="mt-4 font-semibold text-ink group-hover:text-accent-ink transition">
                        Categorías
                    </h3>

                    <p class="mt-1 text-sm text-muted">
                        Gestión y configuración de categorías de inventario.
                    </p>
                </a>
                @endif

                {{-- Tipos de equipo --}}
                @if (auth()->user()->can('catalogos.tipos-equipo.ver'))
                <a
                    href="{{ route('catalogos.tipos-equipo') }}"
                    class="group block rounded-xl bg-surface p-6 shadow-sm transition hover:shadow-md"
                >
                    <div class="flex items-center justify-between">
                        <div class="rounded-lg bg-accent-soft p-3 text-accent-ink group-hover:bg-accent group-hover:text-on-accent transition">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                            </svg>
                        </div>
                        <span class="text-sm font-medium text-accent-ink group-hover:translate-x-1 transition-transform inline-flex items-center">
                            Ir &rarr;
                        </span>
                    </div>

                    <h3 class="mt-4 font-semibold text-ink group-hover:text-accent-ink transition">
                        Tipos de equipo
                    </h3>

                    <p class="mt-1 text-sm text-muted">
                        Catálogo de tipos de equipos tecnológicos.
                    </p>
                </a>
                @endif

                @if (auth()->user()->can('usuarios.ver'))
                    <a
                        href="{{ route('administracion.usuarios') }}"
                        class="group block rounded-xl bg-surface p-6 shadow-sm transition hover:shadow-md"
                    >
                        <div class="flex items-center justify-between">
                            <div class="rounded-lg bg-accent-soft p-3 text-accent-ink group-hover:bg-accent group-hover:text-on-accent transition">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                                </svg>
                            </div>
                            <span class="text-sm font-medium text-accent-ink group-hover:translate-x-1 transition-transform inline-flex items-center">
                                Ir &rarr;
                            </span>
                        </div>

                        <h3 class="mt-4 font-semibold text-ink group-hover:text-accent-ink transition">
                            Usuarios
                        </h3>

                        <p class="mt-1 text-sm text-muted">
                            Administración de cuentas y roles de usuarios.
                        </p>
                    </a>
                @endif

            </div>
        </div>
        @endcanany

    </div>

</x-layouts.app>
