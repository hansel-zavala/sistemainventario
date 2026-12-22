<div class="grid gap-3 text-sm">
    <label class="grid gap-1">
        <span class="flex justify-between gap-2">Tamaño de letra
            <span class="font-semibold tabular-nums" x-text="$wire.{{ $seccion }}.tamano + ' px'"></span>
        </span>
        <input type="range" min="8" max="{{ $seccion === 'titulos' ? 36 : 18 }}" class="h-8 w-full accent-accent"
            x-model.number="$wire.{{ $seccion }}.tamano">
    </label>
    <fieldset class="grid grid-cols-3 gap-1 rounded-xl bg-canvas p-1">
        <legend class="mb-1">Alineación</legend>
        @foreach (['izquierda' => 'Izquierda', 'centro' => 'Centro', 'derecha' => 'Derecha'] as $valor => $nombre)
            <label class="grid min-h-11 cursor-pointer place-items-center rounded-lg text-xs font-semibold has-checked:bg-surface has-checked:text-accent-ink has-checked:shadow-sm focus-within:outline-2 focus-within:outline-accent">
                <input type="radio" name="alineacion-{{ $seccion }}" class="sr-only" value="{{ $valor }}" x-model="$wire.{{ $seccion }}.alineacion">
                {{ $nombre }}
            </label>
        @endforeach
    </fieldset>
    <label class="flex min-h-11 items-center justify-between gap-2">
        Color del texto
        <span class="flex items-center gap-2 font-mono text-xs uppercase">
            <span x-text="$wire.{{ $seccion }}.color"></span>
            <input type="color" class="size-10 cursor-pointer rounded-lg border border-line p-1" x-model="$wire.{{ $seccion }}.color">
        </span>
    </label>
</div>
