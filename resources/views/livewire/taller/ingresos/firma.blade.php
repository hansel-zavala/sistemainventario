@if (auth()->user()->can('taller.ingresos.adjuntar-firma'))
    <form wire:submit="adjuntarFirma" aria-labelledby="firma-ingreso" novalidate class="rounded-xl border border-line bg-surface p-3 sm:p-4">
        <h3 id="firma-ingreso" class="flex items-center gap-2 text-sm font-semibold">
            <x-icon name="audit" class="size-4 text-muted" /> Adjuntar hoja firmada
        </h3>
        <p id="tipos-firma" class="mt-1 text-xs text-muted">Sube una foto JPG o PNG, o un PDF de hasta 10 MB.</p>
        <p id="aviso-firma" class="mt-3 flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
            <x-icon name="shield-alert" class="mt-0.5 size-4 shrink-0" />
            Una vez que guardes la hoja firmada, ya no podrás editar este ingreso.
        </p>
        <label for="archivo-firmado" class="mt-3 block text-sm font-medium text-ink">Copia firmada</label>
        <input id="archivo-firmado" type="file" wire:model="archivo" accept=".pdf,.jpg,.jpeg,.png" aria-describedby="tipos-firma aviso-firma error-archivo"
            @if ($errors->has('archivo')) aria-invalid="true" @endif
            class="mt-1 block w-full rounded-lg border border-line p-1 text-sm text-ink file:mr-3 file:rounded-md file:border-0 file:bg-accent-soft file:px-3 file:py-2 file:font-semibold file:text-accent-ink">
        <p id="error-archivo" class="mt-1 text-sm text-red-700">@error('archivo') {{ $message }} @enderror</p>
        <label class="mt-3 flex items-start gap-2 text-sm text-ink">
            <input type="checkbox" wire:model="confirmarFirma" aria-describedby="error-confirmar-firma" @if ($errors->has('confirmarFirma')) aria-invalid="true" @endif class="mt-0.5 size-4 shrink-0 accent-accent">
            La copia contiene la firma y corresponde al folio {{ $ingreso->folio }}, revisión {{ $ingreso->revision }}.
        </label>
        <p id="error-confirmar-firma" class="mt-1 text-sm text-red-700">@error('confirmarFirma') {{ $message }} @enderror</p>
        <button type="submit" wire:loading.attr="disabled" wire:target="archivo, adjuntarFirma" class="primary-button mt-3 rounded-full">
            <span wire:loading.remove wire:target="adjuntarFirma">Guardar hoja firmada</span>
            <span wire:loading wire:target="adjuntarFirma">Guardando…</span>
        </button>
        <p wire:loading wire:target="archivo" role="status" class="mt-2 text-sm text-muted">Cargando archivo…</p>
    </form>
@endif
