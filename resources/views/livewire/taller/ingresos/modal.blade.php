@php
    $esBorrador = $ingreso !== null;
    $cerrarModal = $esBorrador ? 'cerrarDetalleIngreso' : 'cerrarNuevoIngreso';
@endphp

<div>
    <dialog wire:key="modal-nuevo-ingreso" wire:ignore.self x-data="formWithDiscard(() => [$wire.datos, $wire.equipoId, $wire.equipoTallerId])"
        x-init="$el.showModal()"
        x-on:cancel.prevent="$refs.cerrarIngreso.click()" aria-labelledby="titulo-modal-ingreso" aria-describedby="descripcion-modal-ingreso"
        class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-4xl overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-xl backdrop:bg-overlay">
        <form x-on:submit.prevent="$dispatch('confirm-action', { type: 'issueIntake', run: () => $wire.emitir() })" novalidate class="flex max-h-[calc(100dvh-2rem-2px)] flex-col">
            <header class="flex shrink-0 items-start gap-3 border-b border-line p-4 sm:px-5">
                <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-canvas">
                    <x-icon :name="$esBorrador ? 'edit' : 'entry'" class="size-4" />
                </span>
                <div class="min-w-0 flex-1">
                    <h2 id="titulo-modal-ingreso" class="text-lg font-semibold">{{ $esBorrador ? 'Editar borrador' : 'Nuevo ingreso' }}</h2>
                    <p id="descripcion-modal-ingreso" class="mt-0.5 text-xs text-muted">Registra la recepción y las condiciones del equipo.</p>
                </div>
                <button type="button" x-ref="cerrarIngreso" x-on:click="closeForm(() => $wire.$parent.{{ $cerrarModal }}())"
                    wire:loading.attr="disabled" wire:target="guardarBorrador, emitir" autofocus aria-label="{{ $esBorrador ? 'Cerrar borrador' : 'Cerrar nuevo ingreso' }}"
                    class="inline-flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted hover:bg-canvas hover:text-ink disabled:cursor-not-allowed disabled:opacity-60">
                    <x-icon name="close" class="size-4" />
                </button>
            </header>

            <div class="min-h-0 space-y-4 overflow-y-auto overscroll-contain p-4 sm:px-5">
                @include('livewire.taller.ingresos.avisos')
                @include('livewire.taller.ingresos.campos')
            </div>

            <footer class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t border-line p-4 sm:px-5">
                <p class="text-xs text-muted"><span aria-hidden="true" class="text-red-700">*</span> Campos obligatorios para emitir la hoja</p>
                <div class="ml-auto flex w-full flex-wrap justify-end gap-2 sm:w-auto">
                    <button type="button" x-on:click="closeForm(() => $wire.$parent.{{ $cerrarModal }}())"
                        wire:loading.attr="disabled" wire:target="guardarBorrador, emitir" class="secondary-button grow rounded-full sm:grow-0">
                        Cancelar
                    </button>
                    @if (auth()->user()->can($ingresoId ? 'taller.ingresos.editar' : 'taller.ingresos.crear'))
                        <button type="button" wire:click="guardarBorrador"
                            wire:loading.attr="disabled" wire:target="guardarBorrador, emitir" class="secondary-button grow rounded-full sm:grow-0">
                            <x-icon name="save" class="size-4" /> <span wire:loading.remove wire:target="guardarBorrador">{{ $esBorrador ? 'Guardar cambios' : 'Guardar borrador' }}</span>
                            <span wire:loading wire:target="guardarBorrador">Guardando…</span>
                        </button>
                    @endif
                    @if (auth()->user()->can('taller.ingresos.emitir') && auth()->user()->can($ingresoId ? 'taller.ingresos.editar' : 'taller.ingresos.crear'))
                        <button type="submit" wire:loading.attr="disabled" wire:target="guardarBorrador, emitir"
                            class="primary-button w-full rounded-full sm:w-auto">
                            <x-icon name="audit" class="size-4" /> Emitir hoja de ingreso
                        </button>
                    @endif
                </div>
            </footer>
        </form>
    </dialog>

    @if ($tipoCatalogo !== '')
        <x-catalogos.catalogo-rapido-equipo id="catalogo-taller" :tipo="$tipoCatalogo" :categoria="$categoriaCatalogo" searchable
            :opciones="$opcionesCatalogoExistente" :vinculable="$catalogoVinculable" :vincular-existente="$vincularExistente" />
    @endif
</div>
