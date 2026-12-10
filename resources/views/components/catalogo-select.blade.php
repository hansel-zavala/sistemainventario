@props(['id'])

<div class="relative min-w-0 flex-1">
    <select id="{{ $id }}" {{ $attributes->class('min-h-10 w-full cursor-pointer appearance-none rounded-full border border-field-border bg-surface py-2 pr-9 pl-4 text-sm text-ink invalid:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:cursor-not-allowed disabled:bg-field-disabled disabled:text-muted aria-invalid:border-red-600') }}>
        {{ $slot }}
    </select>
    <x-icon name="chevron" class="pointer-events-none absolute top-1/2 right-3 size-3.5 -translate-y-1/2 rotate-90 text-muted" />
</div>
