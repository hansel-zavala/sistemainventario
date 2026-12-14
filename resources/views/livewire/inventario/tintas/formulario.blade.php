@php
    $esRegistro = $tintaId === null;
    $claseControl = 'w-full border border-field-border bg-surface px-4 py-2 text-sm text-ink placeholder:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus aria-invalid:border-red-600';
    $claseSelector = $claseControl.' truncate rounded-full pr-9';
    $claseError = 'mt-1 text-sm text-red-700';
    $camposExistencia = [
        'botellasCompletas' => ['Botellas completas', '1', null, $esRegistro ? 'Registra las botellas completas disponibles inicialmente.' : 'Las botellas completas se modifican desde Movimientos → Entradas o Salidas.'],
        'porcentajeBotellaAbierta' => ['Contenido de botella abierta (%)', '0.01', '99.99', $esRegistro ? 'Indica el porcentaje restante. Usa 0 si no hay una botella abierta.' : 'El porcentaje de la botella abierta se actualiza con las recargas de tinta.'],
        'stockMinimoBotellas' => ['Stock mínimo', '0.01', null, 'Se expresa en botellas equivalentes. Por ejemplo, 1 equivale a una botella.'],
    ];
@endphp

<dialog wire:key="modal-tinta" wire:ignore.self x-data x-init="$el.showModal()"
    x-on:cancel.prevent="$wire.cerrarModal()" aria-labelledby="titulo-modal-tinta" aria-describedby="descripcion-modal-tinta"
    class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-[43rem] overflow-y-auto rounded-2xl border border-line bg-surface p-4 text-ink shadow-xl backdrop:bg-overlay sm:px-5">
    <header class="flex items-start gap-3 border-b border-line pb-4">
        <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-canvas"><x-icon name="drop" class="size-4" /></span>
        <div class="min-w-0 flex-1">
            <h2 id="titulo-modal-tinta" class="text-lg font-semibold">{{ $esRegistro ? 'Nueva tinta' : 'Editar tinta' }}</h2>
            <p id="descripcion-modal-tinta" class="mt-0.5 text-xs text-muted">
                {{ $esRegistro ? 'Registra la información de la tinta en el inventario.' : 'Actualiza la información de la tinta en el inventario.' }}
            </p>
        </div>
        <button type="button" wire:click="cerrarModal" autofocus aria-label="Cerrar"
            class="inline-flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted hover:bg-canvas hover:text-ink"><x-icon name="close" class="size-4" /></button>
    </header>

    @if (session()->has('mensajeCatalogo'))
        <p role="status" class="mt-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">{{ session('mensajeCatalogo') }}</p>
    @endif

    <form wire:submit="guardarTinta" class="divide-y divide-line">
        <section aria-labelledby="informacion-tinta" class="py-5">
            <h3 id="informacion-tinta" class="mb-4 flex items-center gap-2 text-sm font-semibold"><x-icon name="audit" class="size-4 text-muted" /> Información general</h3>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="tinta-nombre" class="mb-1 block text-sm font-medium">Nombre o referencia <span aria-hidden="true" class="text-red-600">*</span></label>
                    <input id="tinta-nombre" type="text" wire:model="nombre" required maxlength="150" placeholder="Ej. 544"
                        @error('nombre') aria-invalid="true" aria-describedby="tinta-nombre-error" @enderror class="{{ $claseControl }} rounded-full">
                    @error('nombre') <p id="tinta-nombre-error" class="{{ $claseError }}">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="tinta-marca" class="mb-1 block text-sm font-medium">Marca de impresora</label>
                    <div class="flex items-center gap-1.5">
                        <x-searchable-select id="tinta-marca" label="Marca de impresora" model="marcaId"
                            :options="$marcas->pluck('nombre', 'id')" all-label="Sin marca" :catalog="true" :live="false"
                            :description-id="$categoriaImpresion === null ? 'tinta-marca-ayuda' : null"
                            :error-id="$errors->has('marcaId') ? 'tinta-marca-error' : null"
                            :input-class="$claseSelector" class="flex-1" />
                        @if (auth()->user()->can('catalogos.marcas.crear'))
                            <button type="button" wire:click="abrirModalCatalogo" aria-label="Nueva marca de impresora" title="Nueva marca de impresora"
                                @disabled($categoriaImpresion === null)
                                class="inline-flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-full border border-field-border text-muted hover:bg-canvas hover:text-ink disabled:cursor-not-allowed disabled:opacity-60"><x-icon name="plus" class="size-4" /></button>
                        @endif
                    </div>
                    @if ($categoriaImpresion === null)
                        <p id="tinta-marca-ayuda" class="mt-1 text-sm text-muted">Habilita la categoría Equipos de impresión en Catálogos → Categorías o selecciona «Sin marca».</p>
                    @endif
                    @error('marcaId') <p id="tinta-marca-error" class="{{ $claseError }}">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="tinta-color" class="mb-1 block text-sm font-medium">Color <span aria-hidden="true" class="text-red-600">*</span></label>
                    <x-searchable-select id="tinta-color" label="Color" model="color"
                        :options="array_combine($colorOptions, $colorOptions)" placeholder="Seleccione un color"
                        :catalog="true" :required="true" :live="false" :input-class="$claseSelector"
                        :error-id="$errors->has('color') ? 'tinta-color-error' : null" />
                    @error('color') <p id="tinta-color-error" class="{{ $claseError }}">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="tinta-presentacion" class="mb-1 block text-sm font-medium">Presentación</label>
                    <input id="tinta-presentacion" type="text" wire:model="presentacion" maxlength="100" placeholder="Ej. Botella 65 ml"
                        @error('presentacion') aria-invalid="true" aria-describedby="tinta-presentacion-error" @enderror class="{{ $claseControl }} rounded-full">
                    @error('presentacion') <p id="tinta-presentacion-error" class="{{ $claseError }}">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <section aria-labelledby="existencias-tinta" class="py-5">
            <h3 id="existencias-tinta" class="mb-4 flex items-center gap-2 text-sm font-semibold"><x-icon name="tag" class="size-4 text-muted" /> Existencias</h3>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($camposExistencia as $campo => [$etiqueta, $paso, $maximo, $ayuda])
                    @php
                        $idControl = 'tinta-'.\Illuminate\Support\Str::kebab($campo);
                        $soloLectura = ! $esRegistro && $campo !== 'stockMinimoBotellas';
                    @endphp
                    <div wire:key="{{ $idControl }}">
                        <label for="{{ $idControl }}" class="mb-1 block text-sm font-medium">
                            {{ $etiqueta }} @unless ($soloLectura) <span aria-hidden="true" class="text-red-600">*</span> @endunless
                        </label>
                        <input id="{{ $idControl }}" type="number" wire:model="{{ $campo }}" min="0" step="{{ $paso }}"
                            @if ($maximo !== null) max="{{ $maximo }}" @endif @readonly($soloLectura) @required(! $soloLectura)
                            aria-describedby="{{ $idControl }}-ayuda{{ $errors->has($campo) ? ' '.$idControl.'-error' : '' }}"
                            @error($campo) aria-invalid="true" @enderror class="{{ $claseControl }} rounded-full read-only:bg-field-disabled read-only:text-muted">
                        <p id="{{ $idControl }}-ayuda" class="mt-1 text-xs text-muted">{{ $ayuda }}</p>
                        @error($campo) <p id="{{ $idControl }}-error" class="{{ $claseError }}">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </div>
        </section>

        <section aria-labelledby="datos-adicionales-tinta" class="space-y-3 py-5">
            <h3 id="datos-adicionales-tinta" class="flex items-center gap-2 text-sm font-semibold"><x-icon name="columns" class="size-4 text-muted" /> Información adicional</h3>
            <div>
                <label for="tinta-observaciones" class="mb-1 block text-sm font-medium">Observaciones</label>
                <textarea id="tinta-observaciones" wire:model="observaciones" maxlength="2000" rows="3" placeholder="Información adicional sobre la tinta..."
                    @error('observaciones') aria-invalid="true" aria-describedby="tinta-observaciones-error" @enderror class="{{ $claseControl }} rounded-2xl"></textarea>
                @error('observaciones') <p id="tinta-observaciones-error" class="{{ $claseError }}">{{ $message }}</p> @enderror
            </div>
            <label for="tinta-activa" class="flex w-fit cursor-pointer items-center gap-2 text-sm font-medium">
                <input id="tinta-activa" type="checkbox" wire:model="activoTinta" @disabled(! auth()->user()->can($activoTinta ? 'inventario.tintas.desactivar' : 'inventario.tintas.activar')) class="size-4 accent-accent"
                    @error('activoTinta') aria-invalid="true" aria-describedby="tinta-activa-error" @enderror>
                Tinta activa
            </label>
            @error('activoTinta') <p id="tinta-activa-error" class="{{ $claseError }}">{{ $message }}</p> @enderror
        </section>

        <footer class="flex flex-wrap items-center justify-between gap-3 pt-4">
            <p class="text-xs text-muted"><span class="text-red-600" aria-hidden="true">*</span> Campos obligatorios</p>
            <div class="ml-auto flex flex-wrap justify-end gap-2">
                <button type="button" wire:click="cerrarModal"
                    class="inline-flex min-h-9 cursor-pointer items-center justify-center rounded-full border border-field-border px-4 text-sm font-medium text-ink hover:bg-canvas">Cancelar</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="guardarTinta"
                    class="inline-flex min-h-9 cursor-pointer items-center justify-center gap-2 rounded-full bg-accent px-4 text-sm font-semibold text-on-accent hover:bg-accent-hover disabled:cursor-not-allowed disabled:opacity-60">
                    <x-icon name="save" class="size-4" /> {{ $esRegistro ? 'Guardar tinta' : 'Guardar cambios' }}
                </button>
            </div>
        </footer>
    </form>
</dialog>
