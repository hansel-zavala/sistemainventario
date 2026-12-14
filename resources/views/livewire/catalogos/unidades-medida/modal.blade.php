@php
    $editando = $unidadMedidaId !== null;
    $campos = [
        ['nombreSingular', 'unidad-medida-singular', 'Nombre singular', 'Ej. Litro', 'Se usa cuando la cantidad es uno.', 50, true],
        ['nombrePlural', 'unidad-medida-plural', 'Nombre plural', 'Ej. Litros', 'Se usa cuando la cantidad es distinta de uno.', 50, true],
        ['abreviatura', 'unidad-medida-abreviatura', 'Abreviatura', 'Ej. L', 'Aparece junto al nombre de la unidad en el inventario.', 15, false],
    ];
    $opciones = [
        ['permiteDecimales', 'unidad-medida-decimales', 'Permitir cantidades decimales', 'Habilita cantidades como 1.5 o 2.75.', $permiteDecimales],
        ['activoUnidad', 'unidad-medida-activa', 'Unidad de medida activa', 'Disponible para seleccionar en los registros del inventario.', $activoUnidad],
    ];
@endphp

<dialog wire:key="modal-unidad-medida" wire:ignore.self x-data x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarUnidad.click()" aria-labelledby="unidad-medida-titulo" aria-describedby="unidad-medida-descripcion"
    class="m-auto max-h-none w-[calc(100%-1.5rem)] max-w-lg overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-2xl backdrop:bg-overlay sm:w-[calc(100%-2rem)]">
    <form wire:submit="guardarUnidadMedida" class="flex max-h-[calc(100dvh-1.5rem-2px)] flex-col sm:max-h-[calc(100dvh-2rem-2px)]">
        <header class="flex shrink-0 items-start gap-3 border-b border-line bg-surface px-4 py-4 text-ink sm:gap-4 sm:px-6 sm:py-5">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-canvas text-ink">
                <x-icon name="ruler" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="unidad-medida-titulo" class="text-lg leading-tight font-semibold sm:text-xl">{{ $editando ? 'Editar unidad de medida' : 'Nueva unidad de medida' }}</h2>
                <p id="unidad-medida-descripcion" class="mt-1 text-sm text-muted">Configura la unidad que se usará para registrar las existencias.</p>
            </div>
            <button type="button" x-ref="cerrarUnidad" wire:click="cerrarModal" wire:loading.attr="disabled" wire:target="guardarUnidadMedida"
                aria-label="Cerrar formulario de unidad de medida" class="icon-button rounded-full text-muted hover:bg-canvas hover:text-ink focus-visible:outline-focus disabled:opacity-60">
                <x-icon name="close" class="size-4" />
            </button>
        </header>

        <div class="min-h-0 divide-y divide-line overflow-y-auto overscroll-contain">
            <section aria-labelledby="unidad-medida-informacion" class="space-y-3 px-4 py-4 sm:px-6">
                <h3 id="unidad-medida-informacion" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="audit" class="size-4 text-muted" /> Información de la unidad
                </h3>

                @foreach ($campos as [$campo, $id, $etiqueta, $ejemplo, $ayuda, $limite, $obligatorio])
                    <div wire:key="{{ $id }}-campo">
                        <label for="{{ $id }}" class="mb-1 flex flex-wrap items-center gap-x-2 text-sm font-medium">
                            {{ $etiqueta }}
                            @if ($obligatorio)
                                <span aria-hidden="true" class="text-red-700">*</span>
                            @else
                                <span class="text-xs font-normal text-muted">Opcional</span>
                            @endif
                        </label>
                        <input id="{{ $id }}" type="text" wire:model="{{ $campo }}" @required($obligatorio) maxlength="{{ $limite }}" placeholder="{{ $ejemplo }}"
                            aria-describedby="{{ $id }}-ayuda{{ $errors->has($campo) ? ' '.$id.'-error' : '' }}"
                            @error($campo) aria-invalid="true" @enderror
                            class="min-h-11 w-full rounded-full border border-field-border bg-surface px-4 py-2 text-sm text-ink placeholder:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus aria-invalid:border-red-600">
                        <p id="{{ $id }}-ayuda" class="mt-1 text-xs text-muted">{{ $ayuda }}</p>
                        @error($campo)
                            <p id="{{ $id }}-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach
            </section>

            <section aria-labelledby="unidad-medida-configuracion" class="space-y-3 px-4 py-4 sm:px-6">
                <h3 id="unidad-medida-configuracion" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="columns" class="size-4 text-muted" /> Configuración
                </h3>

                <div class="divide-y divide-line rounded-xl border border-line">
                    @foreach ($opciones as [$campo, $id, $etiqueta, $ayuda, $marcado])
                        <div wire:key="{{ $id }}-opcion" class="first:rounded-t-xl last:rounded-b-xl">
                            <label for="{{ $id }}" class="flex min-h-11 cursor-pointer items-center gap-3 rounded-[inherit] px-3 py-2.5 hover:bg-canvas has-checked:bg-accent-soft">
                                <input id="{{ $id }}" type="checkbox" wire:model="{{ $campo }}" @disabled($campo === 'activoUnidad' && ! auth()->user()->can($activoUnidad ? 'catalogos.unidades-medida.desactivar' : 'catalogos.unidades-medida.activar')) @checked($marcado)
                                    aria-labelledby="{{ $id }}-etiqueta"
                                    aria-describedby="{{ $id }}-ayuda{{ $errors->has($campo) ? ' '.$id.'-error' : '' }}"
                                    @error($campo) aria-invalid="true" @enderror class="peer sr-only">
                                <span aria-hidden="true" class="grid size-5 shrink-0 place-items-center rounded-full border border-field-border bg-surface text-transparent peer-checked:border-accent peer-checked:bg-accent peer-checked:text-on-accent peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-focus">
                                    <x-icon name="check" class="size-3.5" />
                                </span>
                                <span class="min-w-0">
                                    <span id="{{ $id }}-etiqueta" class="block text-sm font-semibold">{{ $etiqueta }}</span>
                                    <span id="{{ $id }}-ayuda" class="mt-1 block text-xs text-muted">{{ $ayuda }}</span>
                                </span>
                            </label>
                            @error($campo)
                                <p id="{{ $id }}-error" class="px-3 pb-2 text-sm text-red-700">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                </div>
            </section>

            <section aria-labelledby="unidad-medida-vista-previa" class="px-4 py-4 sm:px-6">
                <div class="space-y-3 rounded-xl bg-canvas p-3 sm:px-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 id="unidad-medida-vista-previa" class="flex items-center gap-2 text-sm font-semibold">
                            <x-icon name="eye" class="size-4 text-muted" /> Vista previa
                        </h3>
                        <span class="rounded-full px-2 py-0.5 text-xs font-medium"
                            x-bind:class="$wire.activoUnidad ? 'bg-green-100 text-green-800' : 'bg-neutral-state text-neutral-state-ink'"
                            x-text="$wire.activoUnidad ? 'Activa' : 'Inactiva'"></span>
                    </div>
                    <dl class="grid grid-cols-2 gap-3">
                        <div class="min-w-0">
                            <dt class="text-xs text-muted">Cantidad de ejemplo</dt>
                            <dd class="mt-0.5 text-sm font-semibold wrap-anywhere tabular-nums"
                                x-text="($wire.permiteDecimales ? '2.5' : '2') + ' ' + ($wire.abreviatura.trim() || $wire.nombrePlural.trim() || 'unidades')"></dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs text-muted">Nombre mostrado</dt>
                            <dd class="mt-0.5 text-sm font-semibold wrap-anywhere" x-text="$wire.nombrePlural.trim() || 'Unidades'"></dd>
                        </div>
                    </dl>
                </div>
            </section>
        </div>

        <footer class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-line bg-surface px-4 py-3 sm:px-6 sm:py-4">
            <p class="text-xs text-muted"><span aria-hidden="true" class="text-red-700">*</span> Campos obligatorios</p>
            <div class="ml-auto flex w-full flex-wrap gap-2 sm:w-auto">
                <button type="button" wire:click="cerrarModal" wire:loading.attr="disabled" wire:target="guardarUnidadMedida"
                    class="secondary-button grow rounded-full disabled:opacity-60 sm:grow-0">Cancelar</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="guardarUnidadMedida" class="primary-button grow rounded-full sm:grow-0">
                    <x-icon :name="$editando ? 'save' : 'plus'" class="size-4" />
                    <span wire:loading.remove wire:target="guardarUnidadMedida">{{ $editando ? 'Guardar cambios' : 'Crear unidad' }}</span>
                    <span wire:loading wire:target="guardarUnidadMedida">Guardando…</span>
                </button>
            </div>
        </footer>
    </form>
</dialog>
