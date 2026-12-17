<form id="preferencias-reportes" wire:submit="guardar" class="space-y-4 rounded-2xl border border-line bg-surface p-5 text-ink">
    <h2 class="flex items-center gap-2 font-semibold"><x-icon name="chart-column" class="size-5 text-accent" /> Preferencias de reportes</h2>
    <div class="grid gap-4 sm:grid-cols-3">
        @foreach (['formato'=>['Formato preferido',['pdf'=>'PDF','excel'=>'Excel']], 'pagina'=>['Filas del historial',[10=>10,15=>15,25=>25,50=>50]], 'fecha'=>['Hora del historial',[24=>'24 horas',12=>'12 horas']]] as $clave=>[$nombre,$opciones])
            <label class="text-sm font-medium">{{ $nombre }}
                <select wire:model="{{ $clave }}" @error($clave) aria-invalid="true" aria-describedby="error-{{ $clave }}" @enderror
                    class="mt-2 block min-h-11 w-full rounded-full border border-line bg-field px-4">
                    @foreach ($opciones as $valor=>$texto)<option value="{{ $valor }}">{{ $texto }}</option>@endforeach
                </select>
                @error($clave)<span id="error-{{ $clave }}" class="text-sm text-(--notice-error)">{{ $message }}</span>@enderror
            </label>
        @endforeach
    </div>
    @foreach (['resumen'=>'Incluir resumen estadístico por defecto','compacta'=>'Usar filas compactas en el historial'] as $clave=>$nombre)
        <label class="flex cursor-pointer items-center gap-3 text-sm"><input type="checkbox" role="switch" wire:model="{{ $clave }}" class="h-6 w-11 appearance-none rounded-full bg-line p-1 before:block before:size-4 before:rounded-full before:bg-surface checked:bg-accent checked:before:translate-x-5">{{ $nombre }}</label>
    @endforeach
    <div class="flex flex-wrap items-center justify-end gap-3">
        <button type="submit" wire:loading.attr="disabled" class="primary-button rounded-full">
            <span wire:loading.remove wire:target="guardar">Guardar preferencias</span>
            <span wire:loading wire:target="guardar">Guardando…</span>
        </button>
    </div>
</form>
