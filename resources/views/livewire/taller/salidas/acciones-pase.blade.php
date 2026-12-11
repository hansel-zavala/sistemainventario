<div class="flex items-center justify-end gap-1">
    <button type="button" wire:click="editarPase({{ $pase->id }})" wire:loading.attr="disabled" wire:target="editarPase"
        aria-haspopup="dialog" aria-label="Editar pase {{ $pase->folio() }}" title="Editar pase" class="icon-button text-accent">
        <x-icon name="edit" />
    </button>
    <a href="{{ route('taller.salidas.imprimir', $pase) }}" aria-label="Ver pase {{ $pase->folio() }}" title="Ver pase" class="icon-button rounded-full">
        <x-icon name="printer" />
    </a>
</div>
