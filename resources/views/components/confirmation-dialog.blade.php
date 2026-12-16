@props(['id' => 'confirmation', 'type' => null])

<dialog {{ $attributes }} wire:ignore.self x-data="confirmationDialog"
    @if ($type)
        x-init="show({ type: '{{ $type }}', run: () => $wire.confirmar(), cancel: () => $wire.cerrarConfirmacion() })"
    @else
        x-on:confirm-action.window="show($event.detail, $event.target)"
    @endif
    x-on:cancel.prevent="finish(false)" aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-description"
    :aria-busy="busy" :style="{ '--tone': 'var(--notice-' + variant.tone + ')', '--soft': 'var(--notice-' + variant.tone + '-soft)' }"
    class="m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-2xl border border-line bg-surface text-ink shadow-xl backdrop:bg-overlay">
    <div class="flex max-h-[88dvh] flex-col">
        <header class="flex items-center gap-3 px-5 pt-5">
            <span class="grid size-11 shrink-0 place-items-center rounded-full bg-(--soft) text-(--tone)">
                @foreach (['power', 'trash', 'alert-triangle', 'shield', 'history', 'shield-alert'] as $icon)
                    <x-icon :name="$icon" x-show="variant.icon === '{{ $icon }}'" />
                @endforeach
            </span>
            <h2 id="{{ $id }}-title" class="flex-1 text-lg leading-tight font-semibold" x-text="variant.title"></h2>
            <button type="button" x-show="variant.label" x-on:click="finish(false)" :disabled="busy"
                class="icon-button -mr-2 rounded-full disabled:opacity-60" aria-label="Cerrar confirmación">
                <x-icon name="close" />
            </button>
        </header>
        <div id="{{ $id }}-description" class="min-h-0 space-y-3 overflow-y-auto p-5 text-sm leading-6 wrap-anywhere">
            <p x-show="variant.description" x-text="variant.description"></p>
            <p x-show="record" x-text="record" class="rounded-xl border border-line bg-canvas px-3 py-2 font-semibold"></p>
            {{ $slot }}
            <p role="alert" x-show="error" x-text="error" class="text-(--notice-error)"></p>
        </div>
        <footer class="flex flex-wrap justify-end gap-2 border-t border-line p-4">
            <button type="button" autofocus x-ref="cancel" x-on:click="finish(false)" :disabled="busy"
                class="secondary-button rounded-full disabled:opacity-60" x-text="variant.label ? 'Cancelar' : 'Entendido'"></button>
            <button type="button" x-show="variant.label" x-on:click="finish(true)" :disabled="busy || !!error"
                :aria-label="busy ? 'Procesando…' : variant.label"
                class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-full bg-(--tone) px-5 py-2 text-sm font-semibold text-surface hover:brightness-95 disabled:cursor-wait disabled:opacity-60">
                <span x-show="busy" aria-hidden="true" class="size-4 rounded-full border-2 border-current border-r-transparent motion-safe:animate-spin"></span>
                <span role="status" x-text="busy ? 'Procesando…' : variant.label"></span>
            </button>
        </footer>
    </div>
</dialog>
