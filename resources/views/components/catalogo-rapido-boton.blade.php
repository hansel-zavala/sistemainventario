@props(['tipo', 'titulo', 'grupo' => 'datos', 'deshabilitado' => false, 'sinCategoria' => false])

@if ($sinCategoria ? auth()->user()->can(\App\Services\Administracion\Permisos\CatalogoPermisos::catalogoRapido($tipo)) : \App\Services\Administracion\Permisos\CatalogoPermisos::puedeAbrirCatalogo($tipo))
<button type="button" wire:click="abrirModalCatalogo('{{ $tipo }}', '{{ $grupo }}')" wire:loading.attr="disabled"
    aria-label="{{ $titulo }}" title="{{ $titulo }}" @disabled($deshabilitado)
    class="inline-flex size-10 shrink-0 cursor-pointer items-center justify-center rounded-full border border-field-border text-muted enabled:hover:bg-canvas enabled:hover:text-ink focus-visible:outline-focus disabled:cursor-not-allowed disabled:opacity-50">
    <x-icon name="plus" class="size-4" />
</button>
@endif
