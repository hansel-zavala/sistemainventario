<div wire:loading.delay role="status" class="fixed right-4 bottom-4 z-30 rounded-xl border border-line bg-surface px-4 py-2 text-sm shadow-sm">Actualizando…</div>
<div @class(['space-y-2', 'sticky bottom-2 z-10' => $cambios || $errors->has('permisos')])>
    @if (session('permisosGuardados'))
        <div role="status" x-data x-init="setTimeout(() => $el.hidden = true, 4500)"
            class="fixed right-4 bottom-4 left-4 z-30 ml-auto max-w-sm rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-800 shadow-sm">
            {{ session('permisosGuardados') }}
        </div>
    @endif
    @error('permisos')
        <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 shadow-sm">{{ $message }}</div>
    @enderror
    @if ($individual || $estado['editables'])
        <div @class(['flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-surface p-3',
            'border-accent shadow-lg' => $cambios, 'border-line' => ! $cambios])>
            <div aria-live="polite">
                <p class="text-sm font-semibold wrap-anywhere">{{ $cambios ? 'Cambios pendientes' : 'Sin cambios pendientes' }}</p>
                @if ($cambios)
                    <p class="text-xs wrap-anywhere text-muted">{{ $destino }} · {{ $agregados }} por agregar · {{ $retirados }} por retirar</p>
                @endif
            </div>
            <div class="grid w-full grid-cols-2 gap-2 @md:w-auto">
                <button type="button" class="secondary-button px-2 disabled:cursor-not-allowed disabled:opacity-60" wire:click="cancelar" @disabled(! $cambios)>Cancelar cambios</button>
                <button type="button" class="primary-button px-2" wire:click="revisar" @disabled(! $cambios)>
                    <x-icon name="save" class="hidden size-4 shrink-0 @md:block" /> Guardar cambios
                </button>
            </div>
        </div>
    @endif
</div>

@if ($confirmacion)
    @php
        $restablecer = $confirmacion === 'restablecer';
        $resumen = $restablecer ? array_fill_keys($estado['directos'], false) : $cambios;
        $catalogo = \App\Services\CatalogoPermisos::todos();
    @endphp
    <dialog wire:key="confirmacion-{{ $confirmacion }}" wire:ignore.self x-data x-init="$el.showModal()"
        x-on:cancel.prevent="$wire.cerrarConfirmacion()" aria-labelledby="titulo-confirmacion" aria-describedby="alcance-confirmacion"
        class="m-auto max-h-[90dvh] w-[calc(100%-1.5rem)] max-w-lg rounded-2xl border border-line bg-surface text-ink shadow-2xl backdrop:bg-overlay">
        <form wire:submit="confirmar" class="flex max-h-[88dvh] flex-col">
            <header class="flex items-center gap-3 border-b border-line p-4">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-accent-soft text-accent-ink">
                    <x-icon :name="$restablecer ? 'history' : 'shield'" />
                </span>
                <h2 id="titulo-confirmacion" class="text-lg leading-tight font-semibold">
                    {{ $restablecer ? 'Restablecer permisos individuales' : 'Confirmar cambios' }}
                </h2>
            </header>
            <div class="min-h-0 space-y-3 overflow-y-auto p-4 text-sm">
                <p id="alcance-confirmacion" class="wrap-anywhere">
                    @if ($individual)
                        Los cambios solo afectarán a <strong>{{ $destino }}</strong> ({{ $seleccionado->email }}). Se conservarán los permisos heredados del rol.
                    @else
                        Se modificarán los permisos del rol <strong>{{ $destino }}</strong>. Usuarios afectados ({{ $estado['usuarios'] }}).
                    @endif
                </p>
                <p class="font-semibold">{{ $restablecer ? 0 : $agregados }} por agregar · {{ $restablecer ? count($resumen) : $retirados }} por retirar</p>
                <ul class="divide-y divide-line rounded-xl border border-line px-3">
                    @foreach ($resumen as $clave => $agregar)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <span>{{ isset($catalogo[$clave]) ? $catalogo[$clave]['modulo'].' · '.$catalogo[$clave]['nombre'] : $clave }}</span>
                            <span class="{{ $agregar ? 'text-green-700' : 'text-red-700' }} text-xs font-semibold">{{ $agregar ? 'Agregar' : 'Retirar' }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
            <footer class="flex flex-wrap justify-end gap-2 border-t border-line p-4">
                <button type="button" autofocus wire:click="cerrarConfirmacion" wire:loading.attr="disabled" class="secondary-button">Volver</button>
                <button type="submit" class="primary-button">
                    <span wire:loading.remove wire:target="confirmar">{{ $restablecer ? 'Confirmar restablecimiento' : 'Confirmar y guardar' }}</span>
                    <span wire:loading wire:target="confirmar">Guardando…</span>
                </button>
            </footer>
        </form>
    </dialog>
@endif
