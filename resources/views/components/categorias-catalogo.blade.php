@props(['categorias', 'mostrarTipo' => false, 'buscable' => false, 'descripcion' => 'Elige en qué categorías estará disponible este tipo.'])

<fieldset class="min-w-0"
    @if ($buscable)
        data-categorias="{{ $categorias->keyBy('id')->map(fn ($categoria) => [$categoria->nombre, $mostrarTipo ? $categoria->aplica_a : null])->toJson() }}"
        x-data="{
            busqueda: '',
            modulo: '',
            normalizar(texto) { return texto.trim().normalize('NFD').replace(/\p{M}/gu, '').toLowerCase(); },
            coincide(nombre, tipo) { return (!this.modulo || this.modulo === tipo) && this.normalizar(nombre).includes(this.normalizar(this.busqueda)); },
            get resultados() {
                return Object.entries(JSON.parse(this.$root.dataset.categorias))
                    .filter(([, [nombre, tipo]]) => this.coincide(nombre, tipo))
                    .map(([id]) => id);
            },
            seleccionarResultados() {
                this.$wire.categoriaIds = [...new Set([...this.$wire.categoriaIds.map(String), ...this.resultados])];
            },
        }"
        aria-describedby="categorias-catalogo-ayuda{{ $errors->hasAny(['categoriaIds', 'categoriaIds.*']) ? ' categorias-catalogo-error' : '' }}"
    @endif>
    <legend @class(['flex items-center gap-2 text-base font-semibold' => $buscable, 'mb-1 text-sm font-medium text-ink' => ! $buscable])>
        @if ($buscable) <x-icon name="tag" class="size-4 text-muted" /> @endif
        Categorías vinculadas
    </legend>

    @if ($buscable)
        <div class="my-3 flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
            <p id="categorias-catalogo-ayuda" class="text-sm text-muted">{{ $descripcion }}</p>
            <span x-cloak aria-live="polite" class="shrink-0 rounded-full bg-accent-soft px-2.5 py-1 text-xs font-medium text-accent-ink"
                x-text="$wire.categoriaIds.length === 1 ? '1 seleccionada' : $wire.categoriaIds.length + ' seleccionadas'"></span>
        </div>
    @endif

    @if ($categorias->isEmpty())
        <p @class(['text-sm text-muted', 'rounded-xl border border-line bg-canvas px-3 py-3' => $buscable])>Cree una categoría para poder vincularla.</p>
    @else
        <div @class(['rounded-xl border border-line' => $buscable])>
            @if ($buscable)
                <div class="border-b border-line p-3"
                    @if ($mostrarTipo) x-data="{ filtroAbierto: false }" @endif>
                    <div class="flex items-center gap-2">
                        <div class="relative min-w-0 flex-1">
                            <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted" />
                            <input type="search" x-model="busqueda" aria-label="Buscar categoría" placeholder="Buscar categoría…"
                                class="min-h-11 w-full rounded-full border border-line bg-canvas py-2 pr-4 pl-10 text-sm text-ink placeholder:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus">
                        </div>
                        @if ($mostrarTipo)
                            <button type="button" x-ref="botonFiltro" popovertarget="categorias-catalogo-filtro"
                                aria-controls="categorias-catalogo-filtro" aria-expanded="false" x-bind:aria-expanded="filtroAbierto"
                                x-bind:class="modulo ? 'border-accent/25 bg-accent-soft text-accent-ink' : ''"
                                class="secondary-button shrink-0 rounded-full px-3">
                                Filtro <x-icon name="chevron" class="size-3.5" x-bind:class="filtroAbierto ? '-rotate-90' : 'rotate-90'" />
                            </button>
                        @endif
                    </div>
                    @if ($mostrarTipo)
                        <div id="categorias-catalogo-filtro" x-ref="panelFiltro" popover="auto"
                            x-anchor.bottom-end.fixed.offset.8="$refs.botonFiltro" x-on:toggle="filtroAbierto = $event.newState === 'open'"
                            role="group" aria-label="Filtrar categorías por módulo"
                            class="fixed inset-auto m-0 max-h-[50dvh] w-72 max-w-[calc(100vw-1.5rem)] overflow-y-auto rounded-xl border border-line bg-surface p-2 shadow-xl">
                            <div class="grid grid-cols-2 gap-1">
                                @foreach (['' => 'Todos los módulos', 'equipo' => 'Equipos', 'herramienta' => 'Herramientas', 'insumo' => 'Insumos'] as $valor => $etiqueta)
                                    <button type="button" wire:key="categorias-filtro-modulo-{{ $valor }}"
                                        x-on:click="modulo = @js($valor); $refs.panelFiltro.hidePopover(); $refs.botonFiltro.focus({ preventScroll: true })"
                                        x-bind:aria-pressed="modulo === @js($valor)"
                                        class="group flex min-h-10 min-w-0 cursor-pointer items-center justify-between gap-1 rounded-full px-2 text-left text-xs text-ink hover:bg-canvas aria-pressed:bg-accent-soft aria-pressed:font-medium aria-pressed:text-accent-ink sm:px-3 sm:text-sm">
                                        {{ $etiqueta }} <x-icon name="check" class="invisible size-3.5 group-aria-pressed:visible" />
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            <div @class([
                'max-h-40 overflow-y-auto p-2',
                'space-y-1 rounded-lg border border-field-border' => ! $buscable,
                'overscroll-contain' => $buscable,
            ])>
                @foreach ($categorias as $categoria)
                    <label wire:key="categoria-catalogo-{{ $categoria->id }}"
                        @if ($buscable) x-show="coincide(@js($categoria->nombre), @js($mostrarTipo ? $categoria->aplica_a : null))" @endif
                        @class([
                            'flex items-center gap-2 px-2 text-sm',
                            'min-h-10 cursor-pointer rounded-lg text-ink hover:bg-canvas' => $buscable,
                            'min-h-8 text-ink' => ! $buscable,
                        ])>
                        <input type="checkbox" wire:model="categoriaIds" value="{{ $categoria->id }}"
                            @class(['peer sr-only' => $buscable, 'rounded border-field-border' => ! $buscable])>
                        @if ($buscable)
                            <span aria-hidden="true" class="grid size-5 shrink-0 place-items-center rounded-full border border-field-border bg-surface text-transparent peer-checked:border-accent peer-checked:bg-accent peer-checked:text-on-accent peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-focus">
                                <x-icon name="check" class="size-3.5" />
                            </span>
                        @endif
                        <span class="min-w-0 flex-1 wrap-anywhere">
                            {{ $categoria->nombre }}
                            @if ($mostrarTipo && ! $buscable)
                                ({{ \App\Services\Catalogos\CategoriasTable::TYPES[$categoria->aplica_a] }})
                            @endif
                            @unless ($categoria->activo)
                                <span class="text-muted">· Inactiva</span>
                            @endunless
                        </span>
                        @if ($mostrarTipo && $buscable)
                            <span class="shrink-0 text-xs text-muted">{{ \App\Services\Catalogos\CategoriasTable::TYPES[$categoria->aplica_a] }}</span>
                        @endif
                    </label>
                @endforeach

                @if ($buscable)
                    <p x-cloak x-show="resultados.length === 0" role="status" class="px-2 py-3 text-sm text-muted">No se encontraron categorías.</p>
                @endif
            </div>

            @if ($buscable)
                <div class="flex flex-wrap items-center justify-between gap-1 border-t border-line px-2 py-1">
                    <button type="button" x-on:click="seleccionarResultados()" x-bind:disabled="resultados.length === 0"
                        @unless ($mostrarTipo) x-text="busqueda.trim() ? 'Seleccionar resultados' : 'Seleccionar todas'" @endunless
                        class="min-h-10 cursor-pointer rounded-full px-3 text-xs font-medium text-accent-ink hover:bg-accent-soft disabled:cursor-not-allowed disabled:opacity-60">{{ $mostrarTipo ? 'Seleccionar visibles' : 'Seleccionar todas' }}</button>
                    <button type="button" x-on:click="$wire.categoriaIds = []" x-bind:disabled="$wire.categoriaIds.length === 0"
                        class="min-h-10 cursor-pointer rounded-full px-3 text-xs font-medium text-muted hover:bg-canvas disabled:cursor-not-allowed disabled:opacity-60">Limpiar selección</button>
                </div>
            @endif
        </div>
    @endif

    @if ($errors->hasAny(['categoriaIds', 'categoriaIds.*']))
        <div @if ($buscable) id="categorias-catalogo-error" @endif class="mt-1 space-y-1 text-sm text-red-700">
            @error('categoriaIds') <p>{{ $message }}</p> @enderror
            @error('categoriaIds.*') <p>{{ $message }}</p> @enderror
        </div>
    @endif
</fieldset>
