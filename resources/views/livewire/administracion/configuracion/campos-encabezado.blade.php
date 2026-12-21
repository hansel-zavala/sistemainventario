<div>
    <label for="encabezado-logo" class="text-sm font-semibold">Logo institucional</label>
    <input id="encabezado-logo" type="file" wire:model="logo" accept="image/png,image/jpeg"
        class="mt-1 block w-full rounded-xl border border-line p-2 text-sm file:mr-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-accent-soft file:px-3 file:py-2 file:text-accent-ink"
        aria-describedby="encabezado-logo-ayuda @error('logo') encabezado-logo-error @enderror"
        @error('logo') aria-invalid="true" @enderror>
    <p id="encabezado-logo-ayuda" class="mt-1 text-sm text-muted">PNG o JPEG, hasta 512 KB y 1200 × 1200 píxeles.</p>
    <p wire:loading wire:target="logo" role="status" class="mt-1 text-sm text-muted">Cargando imagen…</p>
    @error('logo')
        <p id="encabezado-logo-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
    @enderror
</div>

<div>
    <label for="encabezado-texto" class="text-sm font-semibold">Texto institucional</label>
    @php($errorTexto = $errors->first('texto') ?: ($errors->first('lineas') ?: $errors->first('lineas.*')))
    <textarea id="encabezado-texto" rows="6" maxlength="1200" wire:model.live.debounce.350ms="texto"
        class="mt-1 block w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm"
        aria-describedby="encabezado-texto-ayuda {{ $errorTexto ? 'encabezado-texto-error' : '' }}"
        @if ($errorTexto) aria-invalid="true" @endif></textarea>
    <p id="encabezado-texto-ayuda" class="mt-1 text-sm text-muted">Escribe un dato por línea, hasta ocho líneas de 120 caracteres cada una.</p>
    @if ($errorTexto)
        <p id="encabezado-texto-error" role="alert" class="mt-1 text-sm text-red-700">{{ $errorTexto }}</p>
    @endif
</div>
