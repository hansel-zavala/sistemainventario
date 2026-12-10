<x-layouts.app title="Configuración">
    @php
        $modes = [
            'light' => ['Claro', 'sun'],
            'dark' => ['Oscuro', 'moon'],
            'system' => ['Sistema', 'monitor'],
        ];
        $palettes = [
            'azul-institucional' => ['Azul institucional', 'El azul de la identidad institucional.'],
            'azul-petroleo' => ['Azul petróleo', 'Azul profundo con un matiz gris.'],
            'verde-esmeralda' => ['Verde esmeralda', 'Verde frío con superficies claras y suaves.'],
            'indigo-profundo' => ['Índigo profundo', 'Azul violáceo con acentos definidos.'],
            'gris-grafito' => ['Gris grafito', 'Tonos neutros de gris y carbón.'],
            'verde-oliva' => ['Verde oliva', 'Verde apagado con matices naturales.'],
            'violeta-elegante' => ['Violeta elegante', 'Violeta intenso sobre tonos lavanda.'],
            'terracota-suave' => ['Terracota suave', 'Tonos cálidos de arcilla y crema.'],
            'turquesa-oscuro' => ['Turquesa oscuro', 'Turquesa profundo con matices verdes.'],
        ];
    @endphp

    <div data-appearance-settings data-user-id="{{ auth()->id() }}" data-theme="light" data-palette="azul-institucional"
        class="appearance-settings mx-auto flex max-w-6xl flex-col gap-4 rounded-2xl border border-line bg-canvas p-3 text-ink sm:gap-5 sm:p-5">
        @include('administracion.configuracion.appearance-script')

        <header class="appearance-header relative isolate overflow-hidden rounded-2xl border border-line p-5 shadow-sm sm:p-6">
            <div aria-hidden="true" class="pointer-events-none absolute -top-28 -right-12 -z-10 hidden size-72 text-accent opacity-[0.12] sm:block">
                <div class="absolute inset-0 rounded-full border border-current"></div>
                <div class="absolute inset-6 rounded-full border border-current"></div>
                <div class="absolute inset-12 rounded-full border border-current"></div>
                <div class="absolute inset-[4.5rem] rounded-full border border-current"></div>
                <x-icon name="settings" class="absolute top-[calc(50%+0.5rem)] left-[calc(50%-2rem)] size-16" />
            </div>
            <div class="flex items-center gap-4 sm:gap-5">
                <span class="appearance-emphasis grid size-12 shrink-0 place-items-center rounded-xl bg-accent-soft sm:size-14">
                    <x-icon name="settings" class="size-6 sm:size-7" />
                </span>
                <div class="min-w-0">
                    <p class="appearance-emphasis text-xs font-semibold uppercase tracking-wider">Administración y personalización</p>
                    <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">Configuración</h1>
                    <p class="appearance-header-description mt-1 text-sm">Administra las preferencias visuales de tu cuenta.</p>
                </div>
            </div>
        </header>

        <div class="appearance-columns">
            <nav aria-label="Secciones de configuración" class="rounded-2xl border border-line bg-surface p-2.5">
                <a href="#apariencia" aria-current="page" class="appearance-section-link flex min-h-11 items-center gap-2.5 rounded-xl px-3 text-sm font-semibold motion-safe:transition-colors">
                    <x-icon name="palette" class="size-4" />
                    <span class="flex-1">Apariencia</span>
                    <x-icon name="chevron" class="size-4" />
                </a>
            </nav>

            <section id="apariencia" aria-labelledby="appearance-title" class="min-w-0 scroll-mt-20 rounded-2xl border border-line bg-surface px-3 py-4 sm:p-5">
                <div class="flex items-center gap-3 border-b border-line pb-4">
                    <span class="appearance-emphasis grid size-10 shrink-0 place-items-center rounded-xl bg-accent-soft">
                        <x-icon name="palette" class="size-5" />
                    </span>
                    <div>
                        <h2 id="appearance-title" class="text-lg font-semibold">Apariencia</h2>
                        <p class="text-sm text-muted">Tus cambios se guardan en este navegador.</p>
                    </div>
                </div>

                <fieldset aria-describedby="appearance-mode-help" class="min-w-0 pt-4">
                    <legend class="sr-only">Modo de apariencia</legend>
                    <h3 aria-hidden="true" class="text-base font-semibold">Modo de apariencia</h3>
                    <p id="appearance-mode-help" class="mt-1 mb-3 text-sm text-muted">El modo Sistema sigue la apariencia de tu dispositivo.</p>

                    <div class="appearance-options">
                        @foreach ($modes as $mode => [$label, $icon])
                            <label class="appearance-option flex min-w-0 cursor-pointer flex-col gap-2.5 rounded-xl border border-line bg-surface p-2.5 motion-safe:transition-[border-color]">
                                <input type="radio" name="appearance-mode" value="{{ $mode }}" data-appearance-preference="mode" class="sr-only" @checked($mode === 'system')>
                                @include('administracion.configuracion.mode-preview', ['mode' => $mode])
                                <span class="flex min-w-0 items-center gap-1.5 text-sm font-semibold">
                                    <x-icon :name="$icon" class="size-4" />
                                    <span class="flex-1">{{ $label }}</span>
                                    <span aria-hidden="true" class="appearance-selection grid size-4 shrink-0 place-items-center rounded-full border border-current text-muted">
                                        <x-icon name="check" class="size-3" />
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset aria-describedby="appearance-palette-help" class="mt-5 min-w-0 border-t border-line pt-4">
                    <legend class="sr-only">Paleta de colores</legend>
                    <h3 aria-hidden="true" class="text-base font-semibold">Paleta de colores</h3>
                    <p id="appearance-palette-help" class="mt-1 mb-3 text-sm text-muted">Elige los colores de la vista previa.</p>

                    <div class="appearance-options">
                        @foreach ($palettes as $palette => [$label, $description])
                            <label class="appearance-option flex min-w-0 cursor-pointer flex-col gap-2 rounded-xl border border-line bg-surface p-2.5 motion-safe:transition-[border-color]">
                                <input type="radio" name="appearance-palette" value="{{ $palette }}" data-appearance-preference="palette"
                                    aria-labelledby="appearance-palette-{{ $palette }}" aria-describedby="appearance-description-{{ $palette }}"
                                    class="sr-only" @checked($palette === 'azul-institucional')>
                                <span data-appearance-swatches data-palette="{{ $palette }}" aria-hidden="true" class="appearance-swatches grid grid-cols-4 gap-1">
                                    <span class="appearance-swatch-background h-5 rounded-md"></span>
                                    <span class="appearance-swatch-surface h-5 rounded-md"></span>
                                    <span class="appearance-swatch-soft h-5 rounded-md"></span>
                                    <span class="appearance-swatch-primary h-5 rounded-md"></span>
                                </span>
                                <span class="flex items-start gap-2">
                                    <span id="appearance-palette-{{ $palette }}" class="min-w-0 flex-1 text-sm leading-snug font-semibold">{{ $label }}</span>
                                    <span aria-hidden="true" class="appearance-selection grid size-4 shrink-0 place-items-center rounded-full border border-current text-muted">
                                        <x-icon name="check" class="size-3" />
                                    </span>
                                </span>
                                <span id="appearance-description-{{ $palette }}" class="text-xs leading-snug text-muted">{{ $description }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="mt-5 flex justify-end border-t border-line pt-4">
                    <button type="button" data-appearance-reset class="inline-flex min-h-11 cursor-pointer items-center rounded-full border border-line px-4 text-sm font-semibold hover:bg-canvas motion-safe:transition-colors">
                        Restablecer apariencia
                    </button>
                    <span data-appearance-status role="status" class="sr-only"></span>
                </div>
            </section>
        </div>
    </div>
</x-layouts.app>
