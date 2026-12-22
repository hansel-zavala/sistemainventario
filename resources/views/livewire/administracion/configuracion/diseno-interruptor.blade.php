<label class="flex min-h-11 cursor-pointer items-center justify-between gap-2 text-sm">
    {{ $etiqueta }}
    <input role="switch" type="checkbox" x-model="$wire.{{ $campo }}"
        class="h-6 w-11 shrink-0 cursor-pointer appearance-none rounded-full bg-muted p-1 before:block before:size-4 before:rounded-full before:bg-white checked:bg-accent checked:before:translate-x-5">
</label>
