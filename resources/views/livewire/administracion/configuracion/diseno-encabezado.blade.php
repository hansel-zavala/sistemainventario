@php
    $apartados = [
        'logo' => ['Logo institucional', 'building', 'mostrarLogo', 'Mostrar logo', 'tamanoLogo', 'Tamaño del logo', 20, 160],
        'texto' => ['Texto institucional', 'edit', 'primeraLineaNegrita', 'Primera línea en negrita', 'tamanoTexto', 'Tamaño del texto', 8, 24],
        'distribucion' => ['Distribución del encabezado', 'columns'],
        'color' => ['Color y línea divisoria', 'palette', 'mostrarLinea', 'Mostrar línea divisoria', 'grosorLinea', 'Grosor de línea', 1, 5],
    ];
@endphp
<div class="grid gap-3 text-sm">
    @foreach ($apartados as $id => $apartado)
        <details wire:key="ajustes-{{ $id }}" wire:ignore.self @if ($id === 'logo') open @endif class="group min-w-0 rounded-xl border border-line">
            <summary class="flex min-h-12 cursor-pointer list-none items-center gap-2 px-3 py-3 font-semibold">
                <x-icon :name="$apartado[1]" class="size-4 shrink-0 text-accent-ink" />
                {{ $apartado[0] }}
                <x-icon name="chevron" class="ml-auto size-4 shrink-0 group-open:rotate-90" />
            </summary>
            <div class="grid gap-3 px-3 pb-4">
                @if ($id === 'logo')
                    <div class="flex min-w-0 items-center gap-3 rounded-xl border border-dashed border-line bg-canvas p-3"
                        x-on:dragover.prevent x-on:drop.prevent="choose($event.dataTransfer.files[0])">
                        <img :src="image" alt="Logo institucional" class="size-16 shrink-0 rounded-lg bg-white object-contain p-1">
                        <div class="min-w-0">
                            <label class="relative inline-flex min-h-11 cursor-pointer items-center rounded-lg px-1 font-semibold text-accent-ink focus-within:outline-2 focus-within:outline-accent">
                                Seleccionar imagen
                                <input type="file" accept="image/png,image/jpeg" x-ref="file" x-on:change="choose($event.target.files[0])"
                                    :disabled="uploading" class="absolute inset-0 w-full cursor-pointer opacity-0" aria-describedby="logo-ayuda">
                            </label>
                            <p class="text-xs wrap-anywhere text-muted" x-text="filename || 'O arrastra una imagen aquí'"></p>
                        </div>
                    </div>
                    <p id="logo-ayuda" class="text-xs text-muted">PNG o JPEG, hasta 512 KB y 1200 × 1200 píxeles.</p>
                    <p x-show="uploading" x-cloak role="status">Cargando imagen…</p>
                    <div x-show="fileError" x-cloak class="text-(--notice-error)">
                        <p role="alert" x-text="fileError"></p>
                        <button type="button" class="min-h-11 underline" x-on:click="fileError = ''">Cerrar aviso</button>
                    </div>
                    <button type="button" x-cloak x-show="preview || (custom && !$wire.eliminarLogo)" :disabled="uploading"
                        class="flex min-h-11 items-center gap-2 font-semibold text-(--notice-error)" x-on:click="confirm('removeLogo')">
                        <x-icon name="trash" class="size-4" /> Quitar logo personalizado
                    </button>
                @elseif ($id === 'texto')
                    <label for="encabezado-texto" class="font-semibold">Información institucional</label>
                    <textarea id="encabezado-texto" rows="6" maxlength="1200" x-model="$wire.texto" aria-describedby="ayuda-texto error-texto"
                        :aria-invalid="!!textError" class="w-full rounded-2xl border border-line bg-surface p-3"></textarea>
                    <p id="ayuda-texto" class="text-xs text-muted">Hasta ocho líneas de 120 caracteres cada una.</p>
                    <p id="error-texto" role="alert" x-show="textError" x-text="textError" class="text-(--notice-error)"></p>
                @elseif ($id === 'distribucion')
                    <fieldset class="grid grid-cols-3 gap-2">
                        <legend class="mb-2 text-muted">Posición del logo</legend>
                        @foreach (['izquierda' => 'Izquierda', 'centro' => 'Centro', 'derecha' => 'Derecha'] as $posicion => $nombre)
                            <label class="grid cursor-pointer gap-2 rounded-lg border border-line px-1 py-3 text-center text-xs has-checked:border-accent has-checked:bg-accent-soft has-checked:text-accent-ink focus-within:outline-2 focus-within:outline-accent">
                                <input class="sr-only" type="radio" name="posicion" value="{{ $posicion }}" x-model="$wire.encabezado.distribucion">
                                <span aria-hidden="true" @class(['flex h-10 items-center justify-center gap-1', 'flex-col' => $posicion === 'centro', 'flex-row-reverse' => $posicion === 'derecha'])>
                                    <span class="size-4 rounded-full bg-current"></span>
                                    <span class="h-2.5 w-6 border-y-3 border-current opacity-60"></span>
                                </span>
                                {{ $nombre }}
                            </label>
                        @endforeach
                    </fieldset>
                @else
                    @foreach (['color' => 'Color institucional', 'colorLinea' => 'Color de línea'] as $campo => $nombre)
                        <label class="flex min-h-11 items-center justify-between gap-2">
                            {{ $nombre }}
                            <span class="flex items-center gap-2 font-mono text-xs uppercase">
                                <span x-text="$wire.encabezado.{{ $campo }}"></span>
                                <input type="color" class="size-10 cursor-pointer rounded-lg border border-line p-1" x-model="$wire.encabezado.{{ $campo }}">
                            </span>
                        </label>
                    @endforeach
                @endif
                @if ($id !== 'distribucion')
                    <label class="flex min-h-11 cursor-pointer items-center justify-between gap-2">
                        {{ $apartado[3] }}
                        <input role="switch" type="checkbox" x-model="$wire.encabezado.{{ $apartado[2] }}"
                            class="h-6 w-11 shrink-0 cursor-pointer appearance-none rounded-full bg-muted p-1 before:block before:size-4 before:rounded-full before:bg-white checked:bg-accent checked:before:translate-x-5">
                    </label>
                    <label class="grid gap-1">
                        <span class="flex justify-between gap-2">{{ $apartado[5] }} <span class="font-semibold tabular-nums" x-text="$wire.encabezado.{{ $apartado[4] }} + ' px'"></span></span>
                        <input type="range" min="{{ $apartado[6] }}" max="{{ $apartado[7] }}" class="h-8 w-full accent-accent"
                            x-model.number="$wire.encabezado.{{ $apartado[4] }}">
                    </label>
                @endif
            </div>
        </details>
    @endforeach
</div>
