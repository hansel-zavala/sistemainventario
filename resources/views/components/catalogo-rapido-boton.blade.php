@props(['tipo', 'titulo', 'grupo' => 'datos', 'deshabilitado' => false])

<button type="button" wire:click="abrirModalCatalogo('{{ $tipo }}', '{{ $grupo }}')" wire:loading.attr="disabled"
    aria-label="{{ $titulo }}" title="{{ $titulo }}" @disabled($deshabilitado)
    class="inline-flex size-10 shrink-0 cursor-pointer items-center justify-center rounded-full border border-neutral-300 text-neutral-600 enabled:hover:bg-neutral-100 enabled:hover:text-neutral-900 focus-visible:outline-neutral-600 disabled:cursor-not-allowed disabled:opacity-50">
    <x-icon name="plus" class="size-4" />
</button>
