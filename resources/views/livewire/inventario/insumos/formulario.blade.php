@php
    $esRegistro = $insumoId === null;
    $claseControl = 'w-full border border-field-border bg-surface px-4 py-2 text-sm text-ink placeholder:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:cursor-not-allowed disabled:bg-field-disabled disabled:text-muted aria-invalid:border-red-600';
    $claseError = 'mt-1 text-sm text-red-700';
    $camposCatalogo = [
        ['categoriaId', 'Categoría', $categorias->pluck('nombre', 'id'), 'categoria', 'Nueva categoría'],
        ['marcaId', 'Marca', $marcas->pluck('nombre', 'id'), 'marca', 'Nueva marca'],
        ['unidadMedidaId', 'Unidad de medida', $unidades->mapWithKeys(fn ($unidad) => [
            $unidad->id => $unidad->nombre_singular.($unidad->abreviatura ? ' ('.$unidad->abreviatura.')' : ''),
        ]), 'unidad_medida', 'Nueva unidad de medida'],
    ];
@endphp

<dialog wire:key="modal-insumo" wire:ignore.self x-data x-init="$el.showModal()"
    x-on:cancel.prevent="$wire.cerrarModal()" aria-labelledby="titulo-modal-insumo" aria-describedby="descripcion-modal-insumo"
    class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-[43rem] overflow-y-auto rounded-2xl border border-line bg-surface p-4 text-ink shadow-xl backdrop:bg-overlay sm:px-5">
    <header class="flex items-start gap-3 border-b border-line pb-4">
        <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-canvas">
            <x-icon name="box" class="size-4" />
        </span>
        <div class="min-w-0 flex-1">
            <h2 id="titulo-modal-insumo" class="text-lg font-semibold">{{ $esRegistro ? 'Nuevo insumo' : 'Editar insumo' }}</h2>
            <p id="descripcion-modal-insumo" class="mt-0.5 text-xs text-muted">
                {{ $esRegistro ? 'Registra la información del insumo en el inventario.' : 'Actualiza la información del insumo en el inventario.' }}
            </p>
        </div>
        <button type="button" wire:click="cerrarModal" autofocus aria-label="Cerrar"
            class="inline-flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted hover:bg-canvas hover:text-ink">
            <x-icon name="close" class="size-4" />
        </button>
    </header>

    @if (session()->has('mensajeCatalogo'))
        <p role="status" class="mt-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">{{ session('mensajeCatalogo') }}</p>
    @endif

    <form wire:submit="guardarInsumo" class="divide-y divide-line">
        <section aria-labelledby="informacion-insumo" class="py-5">
            <h3 id="informacion-insumo" class="mb-4 flex items-center gap-2 text-sm font-semibold"><x-icon name="audit" class="size-4 text-muted" /> Información general</h3>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="insumo-nombre" class="mb-1 block text-sm font-medium">Nombre <span aria-hidden="true" class="text-red-600">*</span></label>
                    <input id="insumo-nombre" type="text" wire:model="nombre" required maxlength="150" placeholder="Ej. Conector RJ45"
                        @error('nombre') aria-invalid="true" aria-describedby="insumo-nombre-error" @enderror
                        class="{{ $claseControl }} rounded-full">
                    @error('nombre') <p id="insumo-nombre-error" class="{{ $claseError }}">{{ $message }}</p> @enderror
                </div>

                @foreach ($camposCatalogo as [$campo, $etiqueta, $opciones, $catalogo, $accion])
                    @php
                        $esMarca = $catalogo === 'marca';
                        $inhabilitado = $esMarca && ! $categoriaDisponible;
                        $idControl = 'insumo-catalogo-'.$catalogo;
                    @endphp
                    <div wire:key="insumo-campo-{{ $catalogo }}">
                        <label for="{{ $idControl }}" class="mb-1 block text-sm font-medium">
                            {{ $etiqueta }} @unless ($esMarca) <span aria-hidden="true" class="text-red-600">*</span> @endunless
                        </label>
                        <div class="flex items-center gap-1.5">
                            <x-searchable-select wire:key="{{ $idControl }}-{{ $esMarca ? $categoriaId : 'opciones' }}"
                                :id="$idControl" :label="$etiqueta" :options="$opciones" :model="$campo"
                                :catalog="true" :required="! $esMarca" :live="$catalogo === 'categoria'" :disabled="$inhabilitado"
                                :all-label="$esMarca && ! $inhabilitado ? 'Sin marca' : null"
                                :placeholder="$inhabilitado ? 'Seleccione una categoría activa' : 'Seleccione una opción'"
                                :error-id="$errors->has($campo) ? $idControl.'-error' : null"
                                input-class="{{ $claseControl }} truncate rounded-full pr-9" class="flex-1" />
                            @if (\App\Services\CatalogoPermisos::puedeAbrirCatalogo($catalogo))
                                <button type="button" wire:click="abrirModalCatalogo('{{ $catalogo }}')" aria-label="{{ $accion }}" title="{{ $accion }}" @disabled($inhabilitado)
                                    class="inline-flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-full border border-field-border text-muted hover:bg-canvas hover:text-ink disabled:cursor-not-allowed disabled:opacity-50">
                                    <x-icon name="plus" class="size-4" />
                                </button>
                            @endif
                        </div>
                        @if ($esMarca && $categoriaDisponible && $opciones->isEmpty())
                            <p role="status" class="mt-1 text-xs text-muted">No hay marcas activas vinculadas a esta categoría.</p>
                        @endif
                        @error($campo) <p id="{{ $idControl }}-error" class="{{ $claseError }}">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </div>
        </section>

        <section aria-labelledby="control-insumo" class="py-5">
            <h3 id="control-insumo" class="mb-4 flex items-center gap-2 text-sm font-semibold"><x-icon name="tag" class="size-4 text-muted" /> Existencias</h3>
            <div class="grid gap-3 sm:grid-cols-2">
                <div wire:key="insumo-existencia-cantidad">
                    <label for="insumo-cantidad" class="mb-1 block text-sm font-medium">
                        {{ $esRegistro ? 'Cantidad inicial' : 'Cantidad actual' }} @if ($esRegistro) <span aria-hidden="true" class="text-red-600">*</span> @endif
                    </label>
                    <input id="insumo-cantidad" type="number" wire:model="cantidadActual" min="0" step="0.01" @readonly(! $esRegistro) @required($esRegistro)
                        aria-describedby="{{ $esRegistro ? '' : 'insumo-cantidad-ayuda' }}{{ $errors->has('cantidadActual') ? ' insumo-cantidad-error' : '' }}"
                        @error('cantidadActual') aria-invalid="true" @enderror class="{{ $claseControl }} rounded-full read-only:bg-field-disabled read-only:text-muted">
                    @unless ($esRegistro)
                        <p id="insumo-cantidad-ayuda" class="mt-1 text-xs text-muted">Las existencias se modifican desde Movimientos → Entradas o Salidas.</p>
                    @endunless
                    @error('cantidadActual') <p id="insumo-cantidad-error" class="{{ $claseError }}">{{ $message }}</p> @enderror
                </div>
                <div wire:key="insumo-stock-minimo">
                    <label for="insumo-stock" class="mb-1 block text-sm font-medium">Stock mínimo <span aria-hidden="true" class="text-red-600">*</span></label>
                    <input id="insumo-stock" type="number" wire:model="stockMinimo" min="0" step="0.01" required
                        aria-describedby="insumo-stock-ayuda{{ $errors->has('stockMinimo') ? ' insumo-stock-error' : '' }}"
                        @error('stockMinimo') aria-invalid="true" @enderror class="{{ $claseControl }} rounded-full">
                    <p id="insumo-stock-ayuda" class="mt-1 text-xs text-muted">Define el nivel a partir del cual se muestra la alerta de stock bajo.</p>
                    @error('stockMinimo') <p id="insumo-stock-error" class="{{ $claseError }}">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <section aria-labelledby="datos-adicionales-insumo" class="space-y-3 py-5">
            <h3 id="datos-adicionales-insumo" class="flex items-center gap-2 text-sm font-semibold"><x-icon name="columns" class="size-4 text-muted" /> Información adicional</h3>
            <div>
                <label for="insumo-observaciones" class="mb-1 block text-sm font-medium">Observaciones</label>
                <textarea id="insumo-observaciones" wire:model="observaciones" maxlength="2000" rows="3" placeholder="Información adicional del insumo..."
                    @error('observaciones') aria-invalid="true" aria-describedby="insumo-observaciones-error" @enderror
                    class="{{ $claseControl }} rounded-2xl"></textarea>
                @error('observaciones') <p id="insumo-observaciones-error" class="{{ $claseError }}">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="insumo-activo" class="flex w-fit cursor-pointer items-center gap-2 text-sm font-medium">
                    <input id="insumo-activo" type="checkbox" wire:model="activoInsumo" @disabled(! auth()->user()->can($activoInsumo ? 'inventario.insumos.desactivar' : 'inventario.insumos.activar')) class="size-4 accent-accent"
                        @error('activoInsumo') aria-invalid="true" aria-describedby="insumo-activo-error" @enderror>
                    Insumo activo
                </label>
                @error('activoInsumo') <p id="insumo-activo-error" class="{{ $claseError }}">{{ $message }}</p> @enderror
            </div>
        </section>

        <footer class="flex flex-wrap items-center justify-between gap-3 pt-4">
            <p class="text-xs text-muted"><span class="text-red-600" aria-hidden="true">*</span> Campos obligatorios</p>
            <div class="ml-auto flex flex-wrap justify-end gap-2">
                <button type="button" wire:click="cerrarModal"
                    class="inline-flex min-h-9 cursor-pointer items-center justify-center rounded-full border border-field-border px-4 text-sm font-medium text-ink hover:bg-canvas">Cancelar</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="guardarInsumo"
                    class="inline-flex min-h-9 cursor-pointer items-center justify-center gap-2 rounded-full bg-accent px-4 text-sm font-semibold text-on-accent hover:bg-accent-hover disabled:cursor-not-allowed disabled:opacity-60">
                    <x-icon name="save" class="size-4" /> {{ $esRegistro ? 'Guardar insumo' : 'Guardar cambios' }}
                </button>
            </div>
        </footer>
    </form>
</dialog>
