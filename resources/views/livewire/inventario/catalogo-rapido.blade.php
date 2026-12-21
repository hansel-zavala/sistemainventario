@php
    $esUnidad = $tipoCatalogo === 'unidad_medida';
    $titulo = match ($tipoCatalogo) {
        'categoria' => 'Nueva categoría',
        'marca' => 'Marca',
        'unidad_medida' => 'Nueva unidad de medida',
        default => 'Nuevo registro',
    };
    $campos = $esUnidad ? [
        ['nuevoNombreCatalogo', 'Nombre en singular', 'Ej. Pieza, Metro, Litro', true],
        ['nuevoNombrePluralUnidad', 'Nombre en plural', 'Ej. Piezas, Metros, Litros', true],
        ['nuevaAbreviaturaUnidad', 'Abreviatura', 'Ej. pza, m, l', false],
    ] : [
        ['nuevoNombreCatalogo', 'Nombre', $tipoCatalogo === 'categoria' ? $ejemploCategoria : $ejemploMarca, true],
    ];
@endphp

<dialog wire:key="modal-catalogo-{{ $prefijo }}" wire:ignore.self x-data x-init="$el.showModal()"
    x-on:cancel.prevent="$wire.cerrarModalCatalogo()" aria-labelledby="titulo-modal-catalogo-{{ $prefijo }}"
    class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-md overflow-y-auto rounded-xl bg-surface p-6 shadow-xl backdrop:bg-overlay">
    <header class="mb-4 flex items-center justify-between gap-3">
        <div>
            <h3 id="titulo-modal-catalogo-{{ $prefijo }}" class="text-lg font-bold text-ink">{{ $titulo }}</h3>
            @unless ($catalogoVinculable)
                <p class="text-xs text-muted">{{ $esUnidad ? 'Indica los nombres y si la unidad admite cantidades decimales.' : 'Ingrese el nombre para registrarlo rápidamente.' }}</p>
            @endunless
        </div>
        <button type="button" wire:click="cerrarModalCatalogo" autofocus aria-label="Cerrar catálogo rápido"
            class="inline-flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted hover:bg-canvas hover:text-ink">
            <x-icon name="close" class="size-4" />
        </button>
    </header>

    <form wire:submit="guardarCatalogoRapido" class="space-y-4">
        @if ($catalogoVinculable)
            @if (auth()->user()->can(\App\Services\Administracion\Permisos\CatalogoPermisos::catalogoRapido($tipoCatalogo, true)))
                <x-catalogos.catalogo-rapido-vinculo :tipo="$tipoCatalogo" :categoria="$categoriaCatalogo" :opciones="$opcionesCatalogoExistente"
                    :vincular-existente="$vincularExistente" placeholder="Seleccione una marca existente" />
            @endif
        @endif

        @unless ($catalogoVinculable && $vincularExistente)
            @foreach ($campos as [$campo, $etiqueta, $ejemplo, $obligatorio])
                @php($idControl = $prefijo.'-catalogo-rapido-'.$campo)
                <div wire:key="campo-{{ $idControl }}">
                    <label for="{{ $idControl }}" class="mb-1 block text-sm font-medium text-ink">
                        {{ $etiqueta }} @if ($obligatorio) <span aria-hidden="true" class="text-red-600">*</span> @endif
                    </label>
                    <input id="{{ $idControl }}" type="text" wire:model="{{ $campo }}" placeholder="{{ $ejemplo }}" @required($obligatorio)
                        @error($campo) aria-invalid="true" aria-describedby="{{ $idControl }}-error" @enderror
                        class="w-full rounded-full border border-field-border px-4 py-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus aria-invalid:border-red-600">
                    @error($campo) <p id="{{ $idControl }}-error" class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
            @endforeach

            @if ($esUnidad)
                <label for="{{ $prefijo }}-catalogo-rapido-decimales" class="flex items-center gap-2 text-sm text-ink">
                    <input id="{{ $prefijo }}-catalogo-rapido-decimales" type="checkbox" wire:model="nuevoPermiteDecimalesUnidad" class="size-4 accent-accent">
                    Permite cantidades decimales
                </label>
            @endif
        @endunless

        <footer class="flex flex-wrap justify-end gap-3 border-t border-line pt-4">
            <button type="button" wire:click="cerrarModalCatalogo"
                class="cursor-pointer rounded-full border border-field-border px-4 py-2 text-sm text-ink hover:bg-accent-soft">Cancelar</button>
            <button type="submit" wire:loading.attr="disabled" wire:target="guardarCatalogoRapido"
                class="cursor-pointer rounded-full bg-accent px-4 py-2 text-sm font-medium text-on-accent hover:bg-accent-hover disabled:cursor-not-allowed disabled:opacity-60">
                <span wire:loading.remove wire:target="guardarCatalogoRapido">{{ $catalogoVinculable && $vincularExistente ? 'Vincular y seleccionar' : 'Guardar' }}</span>
                <span wire:loading wire:target="guardarCatalogoRapido">Guardando…</span>
            </button>
        </footer>
    </form>
</dialog>
