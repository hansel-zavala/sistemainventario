<div class="grid gap-3 text-sm">
    <details class="group rounded-xl border border-line" wire:ignore.self>
        <summary class="flex min-h-12 cursor-pointer list-none items-center gap-2 px-3 font-semibold">
            <x-icon name="palette" class="size-4 text-accent-ink" /> Estilo de los títulos editables
            <x-icon name="chevron" class="ml-auto size-4 group-open:rotate-90" />
        </summary>
        <div class="px-3 pb-2">
            @include('livewire.administracion.configuracion.diseno-estilo', ['seccion' => 'titulos'])
            @include('livewire.administracion.configuracion.diseno-interruptor', ['campo' => 'titulos.negrita', 'etiqueta' => 'Negrita'])
        </div>
    </details>
    <p class="text-xs leading-relaxed text-muted">Escribe hasta 120 caracteres por título. Deja el campo vacío para usar el nombre original.</p>
    @foreach ($titulosEditables as $grupo => $lista)
        <details class="group min-w-0 rounded-xl border border-line" wire:key="grupo-titulos-{{ $loop->index }}" wire:ignore.self @if ($loop->first) open @endif>
            <summary class="flex min-h-12 cursor-pointer list-none items-center gap-2 px-3 font-semibold">
                {{ $grupo }}
                <span class="rounded-full bg-canvas px-2 py-0.5 text-xs text-muted">{{ $lista->count() }}</span>
                <x-icon name="chevron" class="ml-auto size-4 group-open:rotate-90" />
            </summary>
            <div class="max-h-[28rem] divide-y divide-line overflow-y-auto px-3">
                @foreach ($lista as $clave => $documento)
                    <div wire:key="titulo-{{ $clave }}" class="grid gap-1 py-3" x-data="{ id: '{{ $clave }}' }">
                        <div class="flex flex-wrap items-center justify-between gap-1">
                            <label for="titulo-{{ $clave }}" class="font-semibold">{{ $documento['titulo'] }}</label>
                            <span class="text-xs" :class="$wire.personalizados[id].trim() ? 'text-accent-ink' : 'text-muted'"
                                x-text="$wire.personalizados[id].trim() ? 'Personalizado' : 'Predeterminado'"></span>
                        </div>
                        <div class="flex items-center gap-1">
                            <input id="titulo-{{ $clave }}" type="text" maxlength="120" x-model="$wire.personalizados[id]"
                                x-on:focus="documentId = id" placeholder="{{ $documento['titulo'] }}"
                                class="min-h-11 w-full min-w-0 rounded-full border border-line bg-surface px-3">
                            <button type="button" class="icon-button shrink-0 rounded-full text-accent-ink" x-on:click="previewDocument(id)"
                                title="Vista previa" aria-label="Vista previa de {{ $documento['titulo'] }}">
                                <x-icon name="eye" class="size-4" />
                            </button>
                            <button type="button" class="icon-button shrink-0 rounded-full disabled:opacity-40" :disabled="!$wire.personalizados[id]"
                                x-on:click="$wire.personalizados[id] = ''; documentId = id" title="Restablecer título"
                                aria-label="Restablecer título de {{ $documento['titulo'] }}">
                                <x-icon name="history" class="size-4" />
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
        </details>
    @endforeach
</div>
