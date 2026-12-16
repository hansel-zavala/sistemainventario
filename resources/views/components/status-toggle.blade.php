@props(['id', 'active', 'label', 'record'])
@php
    $action = $active ? 'Desactivar' : ($label === 'equipo' ? 'Reactivar' : 'Activar');
@endphp

<button type="button" wire:loading.attr="disabled" aria-haspopup="dialog" data-record="{{ ucfirst($label) }} · {{ $record }}"
    x-on:click.stop="$dispatch('confirm-action', {
        type: '{{ $active ? 'deactivate' : 'activate' }}',
        record: $el.dataset.record,
        run: async () => {
            await $wire.cambiarEstado({{ $id }}, {{ $active ? 'true' : 'false' }})
            return $wire.$errors.first('estadoRegistro') || $wire.$errors.first('estadoEquipo') || $wire.$errors.first('estadoHerramienta')
        }
    })"
    class="icon-button {{ $active ? 'text-red-600' : 'text-green-700' }} disabled:opacity-50"
    title="{{ $action }} {{ $label }}" aria-label="{{ $action }} {{ $label }} {{ $record }}">
    <x-icon name="power" />
</button>
