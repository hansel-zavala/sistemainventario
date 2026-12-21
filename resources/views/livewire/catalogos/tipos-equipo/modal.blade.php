@php
    $editando = $tipoEquipoId !== null;
@endphp

<dialog wire:key="modal-tipo-equipo" wire:ignore.self x-data x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarTipoEquipo.click()" aria-labelledby="tipo-equipo-titulo" aria-describedby="tipo-equipo-descripcion"
    class="m-auto max-h-none w-[calc(100%-1.5rem)] max-w-lg overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-2xl backdrop:bg-overlay sm:w-[calc(100%-2rem)]">
    <form wire:submit="guardarTipoEquipo" class="flex max-h-[calc(100dvh-1.5rem-2px)] flex-col sm:max-h-[calc(100dvh-2rem-2px)]">
        <header class="flex shrink-0 items-start gap-3 border-b border-line bg-surface px-4 py-4 text-ink sm:gap-4 sm:px-6 sm:py-5">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-canvas text-ink">
                <x-icon name="monitor" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="tipo-equipo-titulo" class="text-lg leading-tight font-semibold sm:text-xl">{{ $editando ? 'Editar tipo de equipo' : 'Nuevo tipo de equipo' }}</h2>
                <p id="tipo-equipo-descripcion" class="mt-1 text-sm text-muted">
                    {{ $editando ? 'Actualiza el nombre, las categorías o el estado del tipo.' : 'Define un tipo de equipo y las categorías a las que pertenece.' }}
                </p>
            </div>
            <button type="button" x-ref="cerrarTipoEquipo" wire:click="cerrarModal" wire:loading.attr="disabled" wire:target="guardarTipoEquipo"
                aria-label="Cerrar formulario de tipo de equipo" class="icon-button rounded-full text-muted hover:bg-canvas hover:text-ink focus-visible:outline-focus disabled:opacity-60">
                <x-icon name="close" class="size-4" />
            </button>
        </header>

        <div class="min-h-0 divide-y divide-line overflow-y-auto overscroll-contain">
            <section aria-labelledby="tipo-equipo-informacion" class="space-y-3 px-4 py-4 sm:px-6">
                <h3 id="tipo-equipo-informacion" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="audit" class="size-4 text-muted" /> Información del tipo de equipo
                </h3>

                <div>
                    <label for="tipo-equipo-nombre" class="mb-1 block text-sm font-medium">
                        Nombre del tipo de equipo <span aria-hidden="true" class="text-red-700">*</span>
                    </label>
                    <input id="tipo-equipo-nombre" type="text" wire:model="nombre" required maxlength="100" placeholder="Ej. Impresora"
                        @error('nombre') aria-invalid="true" aria-describedby="tipo-equipo-nombre-error" @enderror
                        class="min-h-11 w-full rounded-full border border-field-border bg-surface px-4 py-2 text-sm text-ink placeholder:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus aria-invalid:border-red-600">
                    @error('nombre')
                        <p id="tipo-equipo-nombre-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>
            </section>

            <div class="px-4 py-4 sm:px-6">
                @if (auth()->user()->can('catalogos.tipos-equipo.vincular-categoria'))
                    <x-catalogos.categorias-catalogo :categorias="$categorias" :buscable="true" />
                @endif
            </div>

            <section aria-labelledby="tipo-equipo-estado" class="space-y-3 px-4 py-4 sm:px-6">
                <h3 id="tipo-equipo-estado" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="power" class="size-4 text-muted" /> Estado del tipo de equipo
                </h3>

                <label for="tipo-equipo-activo" class="group flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border border-line bg-canvas px-3 py-3 hover:border-accent/40 has-checked:border-accent/25 has-checked:bg-accent-soft">
                    <input id="tipo-equipo-activo" type="checkbox" wire:model="activoTipoEquipo" @disabled(! auth()->user()->can($activoTipoEquipo ? 'catalogos.tipos-equipo.desactivar' : 'catalogos.tipos-equipo.activar')) @checked($activoTipoEquipo)
                        aria-labelledby="tipo-equipo-activo-etiqueta"
                        aria-describedby="tipo-equipo-activo-ayuda{{ $errors->has('activoTipoEquipo') ? ' tipo-equipo-activo-error' : '' }}"
                        @error('activoTipoEquipo') aria-invalid="true" @enderror class="peer sr-only">
                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span id="tipo-equipo-activo-etiqueta" class="text-sm font-semibold">Tipo de equipo activo</span>
                            <span aria-hidden="true" class="rounded-full bg-neutral-state px-2 py-0.5 text-xs font-medium text-neutral-state-ink group-has-checked:hidden">Inactivo</span>
                            <span aria-hidden="true" class="hidden rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800 group-has-checked:inline-block">Activo</span>
                        </span>
                        <span id="tipo-equipo-activo-ayuda" class="mt-1 block text-xs text-muted">Habilita este tipo para nuevos registros de equipos.</span>
                    </span>
                    <span aria-hidden="true" class="grid size-5 shrink-0 place-items-center rounded-full border border-field-border bg-surface text-on-accent peer-checked:border-accent peer-checked:bg-accent peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-focus">
                        <x-icon name="check" class="invisible size-3.5 group-has-checked:visible" />
                    </span>
                </label>
                @error('activoTipoEquipo')
                    <p id="tipo-equipo-activo-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </section>
        </div>

        <footer class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-line bg-surface px-4 py-3 sm:px-6 sm:py-4">
            <p class="text-xs text-muted"><span aria-hidden="true" class="text-red-700">*</span> Campos obligatorios</p>
            <div class="ml-auto flex w-full flex-wrap gap-2 sm:w-auto">
                <button type="button" wire:click="cerrarModal" wire:loading.attr="disabled" wire:target="guardarTipoEquipo"
                    class="secondary-button grow rounded-full disabled:opacity-60 sm:grow-0">Cancelar</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="guardarTipoEquipo" class="primary-button grow rounded-full sm:grow-0">
                    <x-icon :name="$editando ? 'save' : 'plus'" class="size-4" />
                    <span wire:loading.remove wire:target="guardarTipoEquipo">{{ $editando ? 'Guardar cambios' : 'Crear tipo' }}</span>
                    <span wire:loading wire:target="guardarTipoEquipo">Guardando…</span>
                </button>
            </div>
        </footer>
    </form>
</dialog>
