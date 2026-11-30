@props(['id'])

<div class="relative min-w-0 flex-1">
    <select id="{{ $id }}" {{ $attributes->class('min-h-10 w-full cursor-pointer appearance-none rounded-full border border-neutral-300 bg-white py-2 pr-9 pl-4 text-sm text-neutral-900 invalid:text-neutral-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neutral-600 disabled:cursor-not-allowed disabled:bg-neutral-100 disabled:text-neutral-500 aria-invalid:border-red-600') }}>
        {{ $slot }}
    </select>
    <x-icon name="chevron" class="pointer-events-none absolute top-1/2 right-3 size-3.5 -translate-y-1/2 rotate-90 text-neutral-500" />
</div>
