@php
    $editando = $marcaId !== null;
@endphp

<dialog wire:key="modal-marca" wire:ignore.self x-data x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarMarca.click()" aria-labelledby="marca-titulo" aria-describedby="marca-descripcion"
    class="m-auto max-h-none w-[calc(100%-1.5rem)] max-w-lg overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-2xl backdrop:bg-black/50 sm:w-[calc(100%-2rem)]">
    <form wire:submit="guardarMarca" class="flex max-h-[calc(100dvh-1.5rem-2px)] flex-col sm:max-h-[calc(100dvh-2rem-2px)]">
        <header class="flex shrink-0 items-start gap-3 border-b border-neutral-200 bg-surface px-4 py-4 text-neutral-900 sm:gap-4 sm:px-6 sm:py-5">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-neutral-100 text-neutral-700">
                <x-icon name="brand" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="marca-titulo" class="text-lg leading-tight font-semibold sm:text-xl">{{ $editando ? 'Editar marca' : 'Nueva marca' }}</h2>
                <p id="marca-descripcion" class="mt-1 text-sm text-neutral-600">
                    {{ $editando ? 'Actualiza el nombre, las categorías o el estado de la marca.' : 'Registra una marca y vincúlala a categorías del inventario.' }}
                </p>
            </div>
            <button type="button" x-ref="cerrarMarca" wire:click="cerrarModal" wire:loading.attr="disabled" wire:target="guardarMarca"
                aria-label="Cerrar formulario de marca" class="icon-button rounded-full text-neutral-600 hover:bg-neutral-100 hover:text-neutral-900 focus-visible:outline-neutral-700 disabled:opacity-60">
                <x-icon name="close" class="size-4" />
            </button>
        </header>

        <div class="min-h-0 divide-y divide-neutral-200 overflow-y-auto overscroll-contain">
            <section aria-labelledby="marca-informacion" class="space-y-3 px-4 py-4 sm:px-6">
                <h3 id="marca-informacion" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="audit" class="size-4 text-muted" /> Información de la marca
                </h3>

                <div>
                    <label for="marca-nombre" class="mb-1 block text-sm font-medium">
                        Nombre de la marca <span aria-hidden="true" class="text-red-700">*</span>
                    </label>
                    <input id="marca-nombre" type="text" wire:model="nombre" required maxlength="100" placeholder="Ej. Epson"
                        @error('nombre') aria-invalid="true" aria-describedby="marca-nombre-error" @enderror
                        class="min-h-11 w-full rounded-full border border-slate-300 bg-surface px-4 py-2 text-sm text-ink placeholder:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent aria-invalid:border-red-600">
                    @error('nombre')
                        <p id="marca-nombre-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>
            </section>

            <div class="px-4 py-4 sm:px-6">
                <x-categorias-catalogo :categorias="$categorias" :buscable="true" :mostrar-tipo="true"
                    descripcion="Elige las categorías donde estará disponible la marca." />
            </div>

            <section aria-labelledby="marca-estado" class="space-y-3 px-4 py-4 sm:px-6">
                <h3 id="marca-estado" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="power" class="size-4 text-muted" /> Estado de la marca
                </h3>

                <label for="marca-activo" class="group flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border border-line bg-canvas px-3 py-3 hover:border-accent/40 has-checked:border-accent/25 has-checked:bg-accent-soft">
                    <input id="marca-activo" type="checkbox" wire:model="activoMarca" @checked($activoMarca)
                        aria-labelledby="marca-activo-etiqueta"
                        aria-describedby="marca-activo-ayuda{{ $errors->has('activoMarca') ? ' marca-activo-error' : '' }}"
                        @error('activoMarca') aria-invalid="true" @enderror class="peer sr-only">
                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span id="marca-activo-etiqueta" class="text-sm font-semibold">Marca activa</span>
                            <span aria-hidden="true" class="rounded-full bg-neutral-200 px-2 py-0.5 text-xs font-medium text-neutral-700 group-has-checked:hidden">Inactiva</span>
                            <span aria-hidden="true" class="hidden rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800 group-has-checked:inline-block">Activa</span>
                        </span>
                        <span id="marca-activo-ayuda" class="mt-1 block text-xs text-muted">Habilita la marca para nuevos registros en las categorías vinculadas.</span>
                    </span>
                    <span aria-hidden="true" class="grid size-5 shrink-0 place-items-center rounded-full border border-slate-500 bg-surface text-white peer-checked:border-accent peer-checked:bg-accent peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent">
                        <x-icon name="check" class="invisible size-3.5 group-has-checked:visible" />
                    </span>
                </label>
                @error('activoMarca')
                    <p id="marca-activo-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </section>
        </div>

        <footer class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-line bg-surface px-4 py-3 sm:px-6 sm:py-4">
            <p class="text-xs text-muted"><span aria-hidden="true" class="text-red-700">*</span> Campos obligatorios</p>
            <div class="ml-auto flex w-full flex-wrap gap-2 sm:w-auto">
                <button type="button" wire:click="cerrarModal" wire:loading.attr="disabled" wire:target="guardarMarca"
                    class="secondary-button grow rounded-full disabled:opacity-60 sm:grow-0">Cancelar</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="guardarMarca" class="primary-button grow rounded-full sm:grow-0">
                    <x-icon :name="$editando ? 'save' : 'plus'" class="size-4" />
                    <span wire:loading.remove wire:target="guardarMarca">{{ $editando ? 'Guardar cambios' : 'Crear marca' }}</span>
                    <span wire:loading wire:target="guardarMarca">Guardando…</span>
                </button>
            </div>
        </footer>
    </form>
</dialog>
