@props(['activo', 'editable', 'etiqueta', 'accion'])

<button type="button" role="switch" aria-checked="{{ $activo ? 'true' : 'false' }}" aria-label="{{ $etiqueta }}"
    @if ($editable) wire:click="{{ $accion }}" wire:loading.attr="disabled" @else disabled @endif
    {{ $attributes->class('inline-flex min-h-11 min-w-11 shrink-0 cursor-pointer items-center justify-center rounded-lg disabled:cursor-not-allowed') }}>
    <span aria-hidden="true" @class([
        'flex h-6 w-11 items-center rounded-full p-0.5 motion-safe:transition-colors',
        'bg-accent' => $activo, 'bg-muted' => ! $activo,
    ])>
        <span @class(['grid size-5 place-items-center rounded-full bg-on-accent text-neutral-state-ink shadow-sm motion-safe:transition-transform', 'translate-x-5' => $activo])>
            @unless ($editable)
                <x-icon name="lock" class="size-3.5 text-gray-800" />
            @endunless
        </span>
    </span>
</button>
