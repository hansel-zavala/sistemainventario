@props(['actualizado'])

<span class="text-sm text-muted">Última actualización · <time class="font-medium text-ink tabular-nums">{{ $actualizado }}</time></span>
<a data-actualizar href="{{ route('dashboard') }}" class="secondary-button rounded-full text-accent-ink hover:bg-accent-soft">
    <x-icon name="history" class="size-4" /> Actualizar
</a>
