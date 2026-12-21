@props(['tipo', 'categoria', 'opciones', 'vincularExistente', 'placeholder' => 'Seleccione una opción de equipos existente', 'searchable' => false])

<div class="space-y-3">
    <p class="text-sm text-ink">
        @if ($categoria)
            Categoría: <strong>{{ $categoria->nombre }}</strong>
        @else
            Seleccione una categoría activa en el formulario de inventario.
        @endif
    </p>

    @can(\App\Services\Administracion\Permisos\CatalogoPermisos::catalogoRapido($tipo))
    <div role="group" aria-label="Acción de catálogo" class="flex flex-wrap gap-2">
        <button
            type="button"
            wire:click="$set('vincularExistente', true)"
            aria-pressed="{{ $vincularExistente ? 'true' : 'false' }}"
            class="cursor-pointer min-h-10 rounded-full border border-field-border px-3 text-sm text-ink aria-pressed:border-focus aria-pressed:bg-accent-soft aria-pressed:text-accent-ink"
        >
            Vincular existente
        </button>
        <button
            type="button"
            wire:click="$set('vincularExistente', false)"
            aria-pressed="{{ $vincularExistente ? 'false' : 'true' }}"
            class="cursor-pointer min-h-10 rounded-full border border-field-border px-3 text-sm text-ink aria-pressed:border-focus aria-pressed:bg-accent-soft aria-pressed:text-accent-ink"
        >
            Crear nuevo
        </button>
    </div>

    @endcan
    @if ($vincularExistente)
        <div wire:key="catalogo-rapido-opciones-{{ $categoria?->id }}">
            <label for="catalogo-existente" class="mb-1 block text-sm font-medium text-ink">
                Opción del catálogo
            </label>
            @if ($searchable)
                <x-searchable-select id="catalogo-existente" label="Opción del catálogo" model="catalogoExistenteId"
                    :options="$opciones->pluck('nombre', 'id')" :placeholder="$placeholder" :disabled="$opciones->isEmpty()"
                    :required="true" :live="false" external-label
                    :error-id="$errors->has('catalogoExistenteId') ? 'error-catalogo-existente' : null" />
            @else
                <select id="catalogo-existente" wire:model="catalogoExistenteId" @disabled($opciones->isEmpty())
                    class="cursor-pointer w-full rounded-full border border-field-border px-4 py-2 disabled:bg-field-disabled">
                    <option value="">{{ $placeholder }}</option>
                    @foreach ($opciones as $opcion)
                        <option wire:key="catalogo-existente-{{ $opcion->id }}" value="{{ $opcion->id }}">{{ $opcion->nombre }}</option>
                    @endforeach
                </select>
            @endif
            @if ($categoria && $opciones->isEmpty())
                <p class="mt-1 text-sm text-muted">No hay opciones activas. Puede crear una nueva.</p>
            @endif
            @error('catalogoExistenteId')
                <p id="error-catalogo-existente" class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>
    @endif
</div>
