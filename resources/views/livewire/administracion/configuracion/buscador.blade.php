@php
    $activos = collect(array_keys($opciones))->filter(fn ($campo) => $this->{$campo} !== '')->count();
@endphp

<div class="relative" x-data="{ abierto: false }" x-on:click.outside="abierto = false"
    x-on:keydown.escape="abierto = false; $refs.filtros.focus()">
    <div class="flex items-center gap-2">
        <label class="relative min-w-0 flex-1">
            <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted" />
            <input type="search" wire:model.live.debounce.300ms="{{ $campoBusqueda }}" placeholder="{{ $ejemplo }}" aria-label="{{ $etiquetaBusqueda }}"
                class="min-h-11 w-full rounded-full border border-field-border bg-field pr-3 pl-9 text-sm text-ink placeholder:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus">
        </label>
        <button type="button" x-ref="filtros" x-on:click="abierto = !abierto" x-bind:aria-expanded="abierto"
            aria-controls="filtros-{{ $campoBusqueda }}" aria-label="Filtros de {{ $objeto }}"
            class="secondary-button rounded-full px-3 aria-expanded:border-accent aria-expanded:text-accent-ink">
            <x-icon name="columns" class="size-4" />
            <span class="{{ $campoBusqueda === 'buscarUsuario' ? 'sr-only' : 'hidden @sm:inline' }}">Filtros</span>
            @if ($activos)
                <span class="rounded-full bg-accent px-1.5 text-xs text-on-accent">{{ $activos }}</span>
            @endif
        </button>
    </div>
    <div x-cloak x-show="abierto" id="filtros-{{ $campoBusqueda }}"
        class="absolute right-0 z-20 mt-2 w-full max-w-xs space-y-3 rounded-2xl border border-line bg-surface p-3 text-sm shadow-lg">
        @foreach ($opciones as $campo => [$etiqueta, $valores])
            <div>
                <label for="filtro-{{ $campo }}" class="block font-semibold">{{ $etiqueta }}</label>
                <select id="filtro-{{ $campo }}" wire:model.live="{{ $campo }}" class="mt-1 min-h-11 w-full rounded-lg border border-field-border bg-field px-2 font-normal text-ink focus-visible:outline-2 focus-visible:outline-focus">
                    @foreach ($valores as $valor => $texto)
                        <option value="{{ $valor }}">{{ $texto }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
        <div class="flex flex-wrap justify-end gap-2">
            <button type="button" class="secondary-button" wire:click="{{ $limpiar }}">Limpiar</button>
            <button type="button" class="primary-button" x-on:click="abierto = false; $refs.filtros.focus()">Listo</button>
        </div>
    </div>
    @if ($activos || $this->{$campoBusqueda} !== '')
        <button type="button" class="mt-1 min-h-11 cursor-pointer text-sm font-semibold text-accent-ink hover:underline"
            wire:click="{{ $limpiar }}">Limpiar búsqueda y filtros</button>
    @endif
</div>
