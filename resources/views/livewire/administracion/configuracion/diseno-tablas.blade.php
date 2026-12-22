<fieldset class="@container min-w-0">
    <legend class="text-sm font-semibold">Plantilla de tabla</legend>
    <p class="mt-1 mb-4 text-xs text-muted">Elige un estilo para las tablas de todos los documentos.</p>
    <div class="grid gap-3 @xs:grid-cols-2">
        @foreach ($plantillas as $id => $estilo)
            <div wire:key="plantilla-{{ $id }}" class="relative grid min-w-0 content-start gap-2 rounded-xl border border-line p-3 hover:border-accent focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-accent has-checked:border-accent has-checked:bg-accent-soft has-checked:ring-1 has-checked:ring-accent">
                <input type="radio" name="plantilla" id="plantilla-{{ $id }}" value="{{ $id }}" x-model="$wire.plantilla"
                    class="sr-only" aria-describedby="descripcion-{{ $id }}">
                <label for="plantilla-{{ $id }}" class="flex min-h-6 cursor-pointer items-center justify-between gap-1 text-sm font-semibold after:absolute after:inset-0">
                    {{ $estilo['nombre'] }}
                    <span x-cloak x-show="$wire.plantilla === '{{ $id }}'" class="grid size-5 shrink-0 place-items-center rounded-full bg-accent text-on-accent">
                        <x-icon name="check" class="size-3.5" />
                    </span>
                </label>
                <div class="overflow-hidden rounded-md border border-line">
                    <table aria-hidden="true" class="export-sample text-[0.68rem] leading-tight" :style="tableStyle('{{ $id }}')">
                        <thead><tr><th>Artículo</th><th>Stock</th></tr></thead>
                        <tbody>
                            <tr><td>Monitor</td><td>12</td></tr>
                            <tr><td>Teclado</td><td>24</td></tr>
                        </tbody>
                    </table>
                </div>
                <p id="descripcion-{{ $id }}" class="text-xs leading-relaxed text-muted">{{ $estilo['descripcion'] }}</p>
            </div>
        @endforeach
    </div>
</fieldset>
