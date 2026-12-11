@props(['title', 'description' => null, 'section', 'icon', 'decorated' => true])

<header {{ $attributes->class('page-header relative isolate flex flex-wrap items-center justify-between gap-x-6 gap-y-4 rounded-2xl border border-line px-4 py-5 text-ink shadow-sm sm:p-6') }}>
    @if ($decorated)
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10 hidden overflow-hidden rounded-[inherit] text-accent opacity-[0.12] sm:block">
            <div class="absolute top-1/2 -right-9 grid size-60 -translate-y-1/2 place-items-center">
                <span class="absolute inset-0 rounded-full border border-current"></span>
                <span class="absolute inset-5 rounded-full border border-current"></span>
                <span class="absolute inset-10 rounded-full border border-current"></span>
                <span class="absolute inset-[3.75rem] rounded-full border border-current"></span>
                <x-icon :name="$icon" class="size-20" />
            </div>
        </div>
    @endif

    <div class="flex min-w-0 flex-1 basis-60 items-center gap-3.5 sm:gap-4">
        <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-accent-soft text-accent-ink motion-safe:transition-colors sm:size-14">
            <x-icon :name="$icon" class="size-6 sm:size-7" />
        </span>

        <div class="min-w-0">
            <p class="text-xs leading-snug font-semibold tracking-widest text-accent-ink uppercase">{{ $section }}</p>
            <h1 class="mt-1 text-2xl leading-tight font-bold tracking-tight wrap-anywhere">{{ $title }}</h1>
            @if ($description)
                <p class="page-header-description mt-1 text-sm leading-snug">{{ $description }}</p>
            @endif
        </div>
    </div>

    @isset($actions)
        <div class="page-header-actions flex w-full min-w-0 flex-wrap items-center gap-2 sm:w-auto">
            {{ $actions }}
        </div>
    @endisset
</header>
