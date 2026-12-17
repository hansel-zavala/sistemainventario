@props(['currentSection', 'currentPage'])

<header class="sticky top-0 z-30 flex h-20 items-center justify-between gap-4 border-b border-line bg-surface px-4 sm:px-6 lg:px-8">
    <div class="flex min-w-0 items-center gap-3 sm:gap-4">
        <button type="button" data-sidebar-toggle aria-label="Abrir menú" aria-controls="app-sidebar" aria-expanded="false" class="icon-button"><x-icon name="menu" /></button>
        <nav aria-label="Ubicación actual" class="min-w-0">
            <ol class="flex min-w-0 items-center gap-2 text-sm">
                @if ($currentSection)
                    <li class="hidden text-muted sm:block">{{ $currentSection }}</li>
                    <li aria-hidden="true" class="hidden text-muted sm:block"><x-icon name="chevron" class="size-3" /></li>
                @endif
                <li aria-current="page" class="truncate font-semibold text-ink">{{ $currentPage }}</li>
            </ol>
        </nav>
    </div>
    <livewire:centro-notificaciones />
</header>
