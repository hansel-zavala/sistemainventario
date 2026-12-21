<form x-data="formWithDiscard(() => [$wire.datosAlta])"
    x-on:submit.prevent="$dispatch('confirm-action', { type: 'registerEquipment', run: () => $wire.darDeAlta() })" class="mt-4 space-y-4" novalidate>
    <p class="text-sm text-muted">Revisa los datos que se guardarán en la ficha de Inventario.</p>
    @if ($errors->has('datosAlta.*'))
        <p role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">Revisa los campos señalados para dar de alta el equipo.</p>
    @endif
    <div class="grid gap-4 sm:grid-cols-2">
        @php
            $categoriaId = $datosAlta['categoria_alta_id'] ?? null;
            $sinCategoriaActiva = ! $categoriasAlta->contains('id', $categoriaId);
        @endphp
        @include('livewire.taller.ingresos.campos-alta', ['grupo' => 'datosAlta'])
        @foreach (['tipo_equipo' => 'Tipo de equipo', 'marca' => 'Marca'] as $campo => $etiqueta)
            <div>
                <label for="alta-{{ $campo }}" class="block text-sm font-medium text-ink">{{ $etiqueta }}</label>
                <div class="mt-1 flex items-center gap-2">
                    <x-searchable-select id="alta-{{ $campo }}" :label="$etiqueta" model="datosAlta.{{ $campo }}"
                        wire:key="alta-{{ $campo }}-{{ $categoriaId ?? 'sin-categoria' }}"
                        :options="collect($opcionesAlta[$campo])->mapWithKeys(fn (string $nombre) => [$nombre => $nombre])"
                        :required="true" :disabled="$sinCategoriaActiva" :live="false" external-label
                        :placeholder="$sinCategoriaActiva ? 'Selecciona una categoría activa' : 'Selecciona una opción'"
                        :error-id="$errors->has('datosAlta.'.$campo) ? 'alta-error-'.$campo : null" class="flex-1" />
                    <x-catalogos.catalogo-rapido-boton :tipo="$campo" grupo="datosAlta"
                        :titulo="$campo === 'tipo_equipo' ? 'Nuevo tipo de equipo' : 'Nueva marca'" :deshabilitado="$sinCategoriaActiva" />
                </div>
                @if (filled($ingreso->{$campo}) && ($datosAlta[$campo] ?? null) !== $ingreso->{$campo})
                    <p class="mt-1 text-sm text-muted">En la hoja de ingreso aparece {{ $ingreso->{$campo} }}.</p>
                @endif
                <p id="alta-error-{{ $campo }}" class="mt-1 text-sm text-red-700">@error('datosAlta.'.$campo) {{ $message }} @enderror</p>
            </div>
        @endforeach
        <div>
            <label for="alta-departamento" class="block text-sm font-medium text-ink">Departamento de procedencia</label>
            <div class="mt-1 flex items-center gap-2">
                <x-searchable-select id="alta-departamento" label="Departamento de procedencia" model="datosAlta.departamento_id"
                    :options="$departamentos->pluck('nombre', 'id')" :required="true" :live="false" external-label
                    placeholder="Selecciona un departamento" :error-id="$errors->has('datosAlta.departamento_id') ? 'alta-error-departamento' : null" class="flex-1" />
                <x-catalogos.catalogo-rapido-boton tipo="departamento" titulo="Nuevo departamento" grupo="datosAlta" />
            </div>
            <p id="alta-error-departamento" class="mt-1 text-sm text-red-700">@error('datosAlta.departamento_id') {{ $message }} @enderror</p>
        </div>
        @foreach (['numero_inventario' => ['Número de inventario', 100], 'modelo' => ['Modelo', 100], 'color' => ['Color', 50]] as $campo => [$etiqueta, $longitud])
            <div wire:key="alta-campo-{{ $campo }}">
                <label for="alta-{{ $campo }}" class="block text-sm font-medium text-ink">{{ $etiqueta }}</label>
                <input id="alta-{{ $campo }}" type="text" wire:model="datosAlta.{{ $campo }}" maxlength="{{ $longitud }}" required
                    aria-describedby="alta-error-{{ $campo }}" @if ($errors->has('datosAlta.'.$campo)) aria-invalid="true" @endif class="profile-input rounded-full mt-1">
                <p id="alta-error-{{ $campo }}" class="mt-1 text-sm text-red-700">@error('datosAlta.'.$campo) {{ $message }} @enderror</p>
            </div>
        @endforeach
        <div class="sm:col-span-2">
            <label for="alta-observaciones" class="block text-sm font-medium text-ink">Observaciones</label>
            <textarea id="alta-observaciones" wire:model="datosAlta.observaciones" rows="3" maxlength="2000" required aria-describedby="alta-error-observaciones"
                @if ($errors->has('datosAlta.observaciones')) aria-invalid="true" @endif class="profile-input mt-1 resize-y"></textarea>
            <p id="alta-error-observaciones" class="mt-1 text-sm text-red-700">@error('datosAlta.observaciones') {{ $message }} @enderror</p>
        </div>
    </div>
    <div class="flex flex-wrap justify-end gap-2">
        <button type="button" x-on:click="closeForm(() => $wire.cancelarAlta())" wire:loading.attr="disabled" class="secondary-button">Cancelar</button>
        <button type="submit" wire:loading.attr="disabled" class="primary-button">Registrar equipo en Inventario</button>
    </div>
</form>
