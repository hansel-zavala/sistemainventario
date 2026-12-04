@php
    $editando = $departamentoId !== null;
    $claseControl = 'min-h-11 w-full rounded-full border border-slate-300 bg-surface px-3 py-2 text-sm text-ink placeholder:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent aria-invalid:border-red-600';
    $claseError = 'mt-1 text-sm text-red-700';
@endphp

<dialog wire:key="modal-departamento" wire:ignore.self x-data x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarDepartamento.click()" aria-labelledby="departamento-titulo" aria-describedby="departamento-descripcion"
    class="m-auto max-h-none w-[calc(100%-1.5rem)] max-w-lg overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-2xl backdrop:bg-black/50 sm:w-[calc(100%-2rem)]">
    <form wire:submit="guardarDepartamento" class="flex max-h-[calc(100dvh-1.5rem-2px)] flex-col sm:max-h-[calc(100dvh-2rem-2px)]">
        <header class="flex shrink-0 items-start gap-3 border-b border-neutral-200 bg-surface px-4 py-4 text-neutral-900 sm:gap-4 sm:px-6 sm:py-5">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-neutral-100 text-neutral-700">
                <x-icon name="building" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="departamento-titulo" class="text-lg leading-tight font-semibold sm:text-xl">{{ $editando ? 'Editar departamento' : 'Nuevo departamento' }}</h2>
                <p id="departamento-descripcion" class="mt-1 text-sm text-neutral-600">
                    {{ $editando ? 'Actualiza el nombre, la sigla o el estado del departamento.' : 'Organiza los movimientos y equipos del inventario por departamento.' }}
                </p>
            </div>
            <button type="button" x-ref="cerrarDepartamento" wire:click="cerrarModal" wire:loading.attr="disabled" wire:target="guardarDepartamento"
                aria-label="Cerrar formulario de departamento" class="icon-button rounded-full text-neutral-600 hover:bg-neutral-100 hover:text-neutral-900 focus-visible:outline-neutral-700 disabled:opacity-60">
                <x-icon name="close" class="size-4" />
            </button>
        </header>

        <div class="min-h-0 divide-y divide-neutral-200 overflow-y-auto overscroll-contain">
            <section aria-labelledby="departamento-informacion" class="space-y-4 px-4 py-4 sm:px-6 sm:py-5">
                <h3 id="departamento-informacion" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="audit" class="size-4 text-muted" /> Información del departamento
                </h3>

                <div>
                    <label for="departamento-nombre" class="mb-1 block text-sm font-medium">
                        Nombre del departamento <span aria-hidden="true" class="text-red-700">*</span>
                    </label>
                    <input id="departamento-nombre" type="text" wire:model="nombre" required maxlength="150" placeholder="Ej. Recursos Humanos"
                        @error('nombre') aria-invalid="true" aria-describedby="departamento-nombre-error" @enderror
                        class="{{ $claseControl }}">
                    @error('nombre')
                        <p id="departamento-nombre-error" class="{{ $claseError }}">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="departamento-sigla" class="mb-1 flex flex-wrap items-center gap-x-2 text-sm font-medium">
                        Sigla <span class="text-xs font-normal text-muted">Opcional</span>
                    </label>
                    <input id="departamento-sigla" type="text" wire:model="sigla" maxlength="20"
                        autocapitalize="characters" placeholder="Ej. RRHH"
                        aria-describedby="departamento-sigla-ayuda{{ $errors->has('sigla') ? ' departamento-sigla-error' : '' }}"
                        @error('sigla') aria-invalid="true" @enderror class="{{ $claseControl }}">
                    <div class="mt-1 flex items-start justify-between gap-3 text-xs text-muted">
                        <p id="departamento-sigla-ayuda">Se guarda en mayúsculas.</p>
                        <span class="shrink-0 tabular-nums" x-text="$wire.sigla.length + '/20'">{{ mb_strlen($sigla) }}/20</span>
                    </div>
                    @error('sigla')
                        <p id="departamento-sigla-error" class="{{ $claseError }}">{{ $message }}</p>
                    @enderror
                </div>
            </section>

            <section aria-labelledby="departamento-estado" class="space-y-3 px-4 py-4 sm:px-6 sm:py-5">
                <h3 id="departamento-estado" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="power" class="size-4 text-muted" /> Estado del departamento
                </h3>

                <label for="departamento-activo" class="group flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border border-line bg-canvas px-3 py-3 hover:border-accent/40 has-checked:border-accent/25 has-checked:bg-accent-soft">
                    <input id="departamento-activo" type="checkbox" wire:model="activoDepartamento" @checked($activoDepartamento)
                        aria-labelledby="departamento-activo-etiqueta"
                        aria-describedby="departamento-activo-ayuda{{ $errors->has('activoDepartamento') ? ' departamento-activo-error' : '' }}"
                        @error('activoDepartamento') aria-invalid="true" @enderror class="peer sr-only">
                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span id="departamento-activo-etiqueta" class="text-sm font-semibold">Departamento activo</span>
                            <span aria-hidden="true" class="rounded-full bg-neutral-200 px-2 py-0.5 text-xs font-medium text-neutral-700 group-has-checked:hidden">Inactivo</span>
                            <span aria-hidden="true" class="hidden rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800 group-has-checked:inline-block">Activo</span>
                        </span>
                        <span id="departamento-activo-ayuda" class="mt-1 block text-xs text-muted">Los departamentos activos aparecen en los formularios del inventario.</span>
                    </span>
                    <span aria-hidden="true" class="grid size-5 shrink-0 place-items-center rounded-full border border-slate-500 bg-surface text-white peer-checked:border-accent peer-checked:bg-accent peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent">
                        <x-icon name="check" class="invisible size-3.5 group-has-checked:visible" />
                    </span>
                </label>
                @error('activoDepartamento')
                    <p id="departamento-activo-error" class="{{ $claseError }}">{{ $message }}</p>
                @enderror
            </section>
        </div>

        <footer class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-line bg-surface px-4 py-3 sm:px-6 sm:py-4">
            <p class="text-xs text-muted"><span aria-hidden="true" class="text-red-700">*</span> Campos obligatorios</p>
            <div class="ml-auto flex w-full flex-wrap gap-2 sm:w-auto">
                <button type="button" wire:click="cerrarModal" wire:loading.attr="disabled" wire:target="guardarDepartamento"
                    class="secondary-button grow rounded-full disabled:opacity-60 sm:grow-0">Cancelar</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="guardarDepartamento" class="primary-button grow rounded-full sm:grow-0">
                    <x-icon :name="$editando ? 'save' : 'plus'" class="size-4" />
                    <span wire:loading.remove wire:target="guardarDepartamento">{{ $editando ? 'Guardar cambios' : 'Crear departamento' }}</span>
                    <span wire:loading wire:target="guardarDepartamento">Guardando…</span>
                </button>
            </div>
        </footer>
    </form>
</dialog>
