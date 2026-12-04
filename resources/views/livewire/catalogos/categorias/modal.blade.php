@php
    $editando = $categoriaId !== null;
    $claseControl = 'min-h-11 w-full rounded-lg border border-slate-300 bg-surface px-3 py-2 text-sm text-ink placeholder:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent aria-invalid:border-red-600';
    $claseError = 'mt-1 text-sm text-red-700';
@endphp

<dialog wire:key="modal-categoria" wire:ignore.self x-data x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarCategoria.click()" aria-labelledby="categoria-titulo" aria-describedby="categoria-descripcion"
    class="m-auto max-h-none w-[calc(100%-1.5rem)] max-w-lg overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-2xl backdrop:bg-black/50 sm:w-[calc(100%-2rem)]">
    <form wire:submit="guardarCategoria" class="flex max-h-[calc(100dvh-1.5rem-2px)] flex-col sm:max-h-[calc(100dvh-2rem-2px)]">
        <header class="flex shrink-0 items-start gap-3 border-b border-neutral-200 bg-surface px-4 py-4 text-neutral-900 sm:gap-4 sm:px-6 sm:py-5">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-neutral-100 text-neutral-700">
                <x-icon name="tag" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="categoria-titulo" class="text-lg leading-tight font-semibold sm:text-xl">{{ $editando ? 'Editar categoría' : 'Nueva categoría' }}</h2>
                <p id="categoria-descripcion" class="mt-1 text-sm text-neutral-600">
                    {{ $editando ? 'Actualiza el nombre, el módulo o el estado de la categoría.' : 'Organiza los artículos del inventario por categoría.' }}
                </p>
            </div>
            <button type="button" x-ref="cerrarCategoria" wire:click="cerrarModal" wire:loading.attr="disabled" wire:target="guardarCategoria"
                aria-label="Cerrar formulario de categoría" class="icon-button rounded-full text-neutral-600 hover:bg-neutral-100 hover:text-neutral-900 focus-visible:outline-neutral-700 disabled:opacity-60">
                <x-icon name="close" class="size-4" />
            </button>
        </header>

        <div class="min-h-0 divide-y divide-neutral-200 overflow-y-auto overscroll-contain">
            <section aria-labelledby="categoria-informacion" class="space-y-4 px-4 py-4 sm:px-6 sm:py-5">
                <h3 id="categoria-informacion" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="catalog" class="size-4 text-muted" /> Información de la categoría
                </h3>

                <div>
                    <label for="categoria-nombre" class="mb-1 block text-sm font-medium">
                        Nombre de la categoría <span aria-hidden="true" class="text-red-700">*</span>
                    </label>
                    <input id="categoria-nombre" type="text" wire:model="nombre" required maxlength="100" placeholder="Ej. Equipos de impresión"
                        @error('nombre') aria-invalid="true" aria-describedby="categoria-nombre-error" @enderror
                        class="{{ $claseControl }}">
                    @error('nombre')
                        <p id="categoria-nombre-error" class="{{ $claseError }}">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="categoria-modulo" class="mb-1 block text-sm font-medium">
                        Aplica a <span aria-hidden="true" class="text-red-700">*</span>
                    </label>
                    <select id="categoria-modulo" wire:model="aplicaA" required
                        aria-describedby="categoria-modulo-ayuda{{ $errors->has('aplicaA') ? ' categoria-modulo-error' : '' }}"
                        @error('aplicaA') aria-invalid="true" @enderror class="{{ $claseControl }} cursor-pointer">
                        <option value="equipo" @selected($aplicaA === 'equipo')>Equipos tecnológicos</option>
                        <option value="herramienta" @selected($aplicaA === 'herramienta')>Herramientas</option>
                        <option value="insumo" @selected($aplicaA === 'insumo')>Insumos</option>
                    </select>
                    <p id="categoria-modulo-ayuda" class="mt-1 text-xs text-muted">Elige el módulo donde se podrá seleccionar la categoría.</p>
                    @error('aplicaA')
                        <p id="categoria-modulo-error" class="{{ $claseError }}">{{ $message }}</p>
                    @enderror
                </div>
            </section>

            <section aria-labelledby="categoria-estado" class="space-y-3 px-4 py-4 sm:px-6 sm:py-5">
                <h3 id="categoria-estado" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="power" class="size-4 text-muted" /> Estado de la categoría
                </h3>

                <label for="categoria-activa" class="group flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border border-line bg-canvas px-3 py-3 hover:border-accent/40 has-checked:border-accent/25 has-checked:bg-accent-soft">
                    <input id="categoria-activa" type="checkbox" wire:model="activoCategoria" @checked($activoCategoria)
                        aria-labelledby="categoria-activa-etiqueta"
                        aria-describedby="categoria-activa-ayuda{{ $errors->has('activoCategoria') ? ' categoria-activa-error' : '' }}"
                        @error('activoCategoria') aria-invalid="true" @enderror class="peer sr-only">
                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span id="categoria-activa-etiqueta" class="text-sm font-semibold">Categoría activa</span>
                            <span aria-hidden="true" class="rounded-full bg-neutral-200 px-2 py-0.5 text-xs font-medium text-neutral-700 group-has-checked:hidden">Inactiva</span>
                            <span aria-hidden="true" class="hidden rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800 group-has-checked:inline-block">Activa</span>
                        </span>
                        <span id="categoria-activa-ayuda" class="mt-1 block text-xs text-muted">Las categorías activas aparecen en los formularios del módulo.</span>
                    </span>
                    <span aria-hidden="true" class="grid size-5 shrink-0 place-items-center rounded-full border border-slate-400 bg-surface text-white peer-checked:border-accent peer-checked:bg-accent peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent">
                        <x-icon name="check" class="invisible size-3.5 group-has-checked:visible" />
                    </span>
                </label>
                @error('activoCategoria')
                    <p id="categoria-activa-error" class="{{ $claseError }}">{{ $message }}</p>
                @enderror
            </section>
        </div>

        <footer class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-line bg-surface px-4 py-3 sm:px-6 sm:py-4">
            <p class="text-xs text-muted"><span aria-hidden="true" class="text-red-700">*</span> Campos obligatorios</p>
            <div class="ml-auto flex w-full flex-wrap gap-2 sm:w-auto">
                <button type="button" wire:click="cerrarModal" wire:loading.attr="disabled" wire:target="guardarCategoria"
                    class="secondary-button grow disabled:opacity-60 sm:grow-0">Cancelar</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="guardarCategoria" class="primary-button grow sm:grow-0">
                    <x-icon :name="$editando ? 'save' : 'plus'" class="size-4" />
                    <span wire:loading.remove wire:target="guardarCategoria">{{ $editando ? 'Guardar cambios' : 'Crear categoría' }}</span>
                    <span wire:loading wire:target="guardarCategoria">Guardando…</span>
                </button>
            </div>
        </footer>
    </form>
</dialog>
