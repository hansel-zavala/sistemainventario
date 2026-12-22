<div class="grid gap-4 text-sm">
    <fieldset class="min-w-0">
        <legend class="mb-2 font-semibold">Tamaño del papel</legend>
        <div class="grid grid-cols-2 gap-2">
            @foreach ($papeles as $id => $papel)
                <label wire:key="papel-{{ $id }}" class="grid cursor-pointer gap-1 rounded-xl border border-line p-3 has-checked:border-accent has-checked:bg-accent-soft focus-within:outline-2 focus-within:outline-accent">
                    <span class="flex items-center justify-between gap-1 font-semibold">
                        {{ $papel['nombre'] }}
                        <input type="radio" name="papel" value="{{ $id }}" x-model="$wire.pagina.papel" class="size-4 accent-accent">
                    </span>
                    <span class="text-xs text-muted tabular-nums">{{ $papel['ancho'] }} × {{ $papel['alto'] }} mm</span>
                </label>
            @endforeach
        </div>
    </fieldset>
    <fieldset>
        <legend class="mb-2 font-semibold">Orientación</legend>
        <div class="grid grid-cols-2 gap-2">
            @foreach (['vertical' => 'Vertical', 'horizontal' => 'Horizontal'] as $id => $nombre)
                <label class="flex min-h-16 cursor-pointer flex-wrap items-center justify-center gap-2 rounded-xl border border-line p-2 font-semibold focus-within:outline-2 focus-within:outline-accent has-checked:border-accent has-checked:bg-accent-soft has-checked:text-accent-ink">
                    <input type="radio" name="orientacion" value="{{ $id }}" x-model="$wire.pagina.orientacion" class="sr-only">
                    <span aria-hidden="true" @class(['rounded-sm border-2 border-current p-1', 'h-7 w-5' => $id === 'vertical', 'h-5 w-7' => $id === 'horizontal'])>
                        <span class="block h-1.5 border-y border-current"></span>
                    </span>
                    {{ $nombre }}
                </label>
            @endforeach
        </div>
    </fieldset>
    <fieldset class="min-w-0 rounded-xl border border-line p-3">
        <legend class="px-1 font-semibold">Márgenes en milímetros</legend>
        <div class="mb-4 grid grid-cols-3 gap-1 rounded-xl bg-canvas p-1">
            @foreach (['Estrecho' => 10, 'Normal' => 15, 'Amplio' => 25] as $nombre => $medida)
                <button type="button" x-on:click="setMargins({{ $medida }})" :aria-pressed="margins.every(value => value === {{ $medida }})"
                    class="grid min-h-11 place-content-center rounded-lg px-1 py-2 text-xs font-semibold hover:bg-surface aria-pressed:bg-surface aria-pressed:text-accent-ink aria-pressed:shadow-sm">
                    {{ $nombre }} <span class="font-normal">{{ $medida }} mm</span>
                </button>
            @endforeach
        </div>
        <div class="grid grid-cols-2 gap-3">
            @foreach (['superior' => 'Superior', 'inferior' => 'Inferior', 'izquierdo' => 'Izquierdo', 'derecho' => 'Derecho'] as $lado => $nombre)
                <label class="grid min-w-0 gap-1 text-xs font-semibold">
                    {{ $nombre }}
                    <input type="number" min="5" max="40" step="1" required x-model.number="$wire.pagina.{{ $lado }}"
                        aria-describedby="limites-margenes" :aria-invalid="!validMargin($wire.pagina.{{ $lado }})"
                        class="min-h-11 w-full rounded-full border border-line bg-surface px-3 text-sm font-normal tabular-nums aria-invalid:border-(--notice-error)">
                </label>
            @endforeach
        </div>
        <p id="limites-margenes" class="mt-3 text-xs text-muted" :class="{ 'text-(--notice-error)': margins.some(value => !validMargin(value)) }">
            Cada margen admite valores enteros de 5 a 40 mm.
        </p>
    </fieldset>
</div>
