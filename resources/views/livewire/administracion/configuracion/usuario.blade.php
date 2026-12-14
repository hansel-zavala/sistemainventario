<span class="flex min-w-0 items-center gap-2.5">
    <span aria-hidden="true" class="grid size-10 shrink-0 place-items-center rounded-full bg-accent-soft text-sm font-bold text-accent-ink">
        {{ str($persona->name)->squish()->explode(' ')->take(2)->map(fn ($parte) => str($parte)->substr(0, 1)->upper())->join('') }}
    </span>
    <span class="min-w-0 flex-1">
        <span class="block font-semibold wrap-anywhere {{ $ficha ? 'text-lg' : 'text-sm' }}">{{ $persona->name }}</span>
        <span class="block wrap-anywhere text-muted {{ $ficha ? 'text-sm' : 'text-xs' }}">{{ $persona->email }}</span>
    </span>
    @if (! $ficha && $usuarioId === $persona->id)
        <x-icon name="check" class="size-4 shrink-0 text-accent-ink" />
    @endif
</span>
<span class="mt-2 flex flex-wrap items-center gap-2 text-xs font-medium">
    <span>{{ $persona->rolesVisibles() }}</span>
    <span class="rounded-full px-2 py-0.5 {{ $persona->activo ? 'bg-emerald-100 text-emerald-900' : 'bg-neutral-state text-neutral-state-ink' }}">
        {{ $persona->activo ? 'Activo' : 'Inactivo' }}
    </span>
    @unless ($ficha)
        <span class="text-muted">{{ $persona->permissions_count }} {{ $persona->permissions_count === 1 ? 'adicional' : 'adicionales' }}</span>
    @endunless
</span>
