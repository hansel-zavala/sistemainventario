@props(['id', 'titulo', 'descripcion', 'icono'])

<header {{ $attributes->class('page-header col-span-full flex min-w-0 flex-wrap items-center justify-between gap-3 rounded-xl border border-line px-4 py-3 sm:px-5') }}>
    <div class="flex min-w-0 flex-1 basis-72 items-center gap-3">
        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-accent-soft text-accent-ink">
            <x-icon :name="$icono" />
        </span>
        <div>
            <h2 id="{{ $id }}" class="text-lg font-semibold text-ink">{{ $titulo }}</h2>
            <p class="page-header-description text-sm">{{ $descripcion }}</p>
        </div>
    </div>
    @if ($slot->isNotEmpty())
        <div class="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted">
            {{ $slot }}
        </div>
    @endif
</header>
