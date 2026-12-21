@php
    $identificacion = $grupo === 'datos' ? $datos : $datosAlta;
    $categoriaId = $identificacion['categoria_alta_id'] ?? null;
    $nombreCategoria = $identificacion['categoria_nombre'] ?? null;
    $soloLectura = $soloLectura ?? false;
@endphp
@if (! isset($campoAlta) || $campoAlta === 'categoria')
<div wire:key="{{ $grupo }}-campo-categoria">
    <label for="{{ $grupo }}-categoria-alta" class="block text-sm font-medium text-ink">
        Categoría @if (! $soloLectura && ($categoriaRequerida ?? true))<span aria-hidden="true" class="text-red-700">*</span>@endif
    </label>
    @if ($soloLectura)
        <input id="{{ $grupo }}-categoria-alta" type="text" value="{{ $nombreCategoria ?? 'Sin registrar' }}" readonly class="profile-input rounded-full mt-1 bg-canvas">
    @else
        @php
            $opcionesCategoria = $categoriasAlta->pluck('nombre', 'id');
            if ($categoriaId && $nombreCategoria && ! $opcionesCategoria->has($categoriaId)) {
                $opcionesCategoria->prepend($nombreCategoria.' (valor guardado)', $categoriaId);
            }
        @endphp
        <div class="mt-1 flex items-center gap-2">
            <x-searchable-select id="{{ $grupo }}-categoria-alta" label="Categoría" model="{{ $grupo }}.categoria_alta_id"
                :options="$opcionesCategoria" :required="$categoriaRequerida ?? true" external-label
                :all-label="($categoriaRequerida ?? true) ? null : 'Sin seleccionar'" placeholder="Selecciona una categoría"
                :error-id="$errors->has($grupo.'.categoria_alta_id') ? $grupo.'-error-categoria' : null" class="flex-1" />
            <x-catalogos.catalogo-rapido-boton tipo="categoria" titulo="Nueva categoría" :grupo="$grupo" />
        </div>
        <p id="{{ $grupo }}-error-categoria" class="mt-1 text-sm text-red-700">@error($grupo.'.categoria_alta_id') {{ $message }} @enderror</p>
    @endif
</div>
@endif
@if (! isset($campoAlta) || $campoAlta === 'numero_serie')
<div wire:key="{{ $grupo }}-campo-numero-serie">
    <label for="{{ $grupo }}-numero-serie" class="block text-sm font-medium text-ink">
        Número de serie @if (! $soloLectura && ($serieRequerida ?? true))<span aria-hidden="true" class="text-red-700">*</span>@endif
    </label>
    @if ($soloLectura)
        <input id="{{ $grupo }}-numero-serie" type="text" value="{{ $identificacion['numero_serie'] ?? 'Sin registrar' }}" readonly class="profile-input rounded-full mt-1 bg-canvas">
    @else
        <input id="{{ $grupo }}-numero-serie" type="text" wire:model="{{ $grupo }}.numero_serie" maxlength="100" placeholder="Serie del fabricante" @required($serieRequerida ?? true)
            aria-describedby="{{ $grupo }}-error-serie" @if ($errors->has($grupo.'.numero_serie')) aria-invalid="true" @endif class="profile-input rounded-full mt-1">
        <p id="{{ $grupo }}-error-serie" class="mt-1 text-sm text-red-700">@error($grupo.'.numero_serie') {{ $message }} @enderror</p>
    @endif
</div>
@endif
