<span aria-hidden="true" class="relative block h-[4.5rem] overflow-hidden rounded-lg border border-line">
    @foreach ($mode === 'system' ? ['dark', 'light'] : [$mode] as $preview)
        <span @class([
            'appearance-miniature absolute inset-0',
            'appearance-miniature-dark' => $preview === 'dark',
            'appearance-miniature-split' => $mode === 'system' && $preview === 'light',
        ])>
            <span class="appearance-miniature-sidebar flex flex-col gap-1.5 p-1.5 pt-3">
                <span class="appearance-miniature-active h-1.5 w-full rounded-full"></span>
                <span class="appearance-miniature-line h-0.5 w-4/5 rounded-full"></span>
                <span class="appearance-miniature-line h-0.5 w-3/4 rounded-full"></span>
                <span class="appearance-miniature-line h-0.5 w-4/5 rounded-full"></span>
            </span>
            <span class="flex min-w-0 flex-col gap-1.5 p-1.5">
                <span class="appearance-miniature-line h-1 shrink-0 rounded-full"></span>
                <span class="appearance-miniature-heading h-4 shrink-0 rounded-sm"></span>
                <span class="appearance-miniature-sidebar flex min-h-0 flex-1 flex-col justify-evenly rounded-sm px-1">
                    <span class="appearance-miniature-heading h-px"></span>
                    <span class="appearance-miniature-heading h-px"></span>
                    <span class="appearance-miniature-heading h-px"></span>
                </span>
            </span>
        </span>
    @endforeach
</span>
