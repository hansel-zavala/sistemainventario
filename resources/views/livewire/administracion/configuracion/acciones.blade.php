<div wire:loading.delay role="status" class="fixed right-4 bottom-4 z-30 rounded-xl border border-line bg-surface px-4 py-2 text-sm shadow-sm">Actualizando…</div>
<div @class(['space-y-2', 'sticky bottom-2 z-10' => $cambios || $errors->has('permisos')])>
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
                <button type="button" class="secondary-button px-2 disabled:cursor-not-allowed disabled:opacity-60" aria-haspopup="dialog"
                    x-on:click="$dispatch('confirm-action', { type: 'discard', run: () => $wire.cancelar() })" @disabled(! $cambios)>Cancelar cambios</button>
                <button type="button" class="primary-button px-2" wire:click="revisar" @disabled(! $cambios)>
                    <x-icon name="save" class="hidden size-4 shrink-0 @md:block" /> Guardar cambios
                </button>
            </div>
        </div>
    @endif
</div>

@if ($confirmacion === 'dependencias')
    @php
        $catalogo = \App\Services\CatalogoPermisos::todos();
        $solicitados = array_map(fn ($clave) => '«'.$catalogo[$clave]['nombre'].'» en '.$catalogo[$clave]['modulo'], $retiro['solicitados']);
    @endphp
    <x-confirmation-dialog id="dependencias" type="disablePermissions" wire:key="confirmacion-dependencias">
        <p>
            Para desactivar <strong>{{ implode(', ', $solicitados) }}</strong>,
            también debes desactivar {{ count($retiro['dependientes']) === 1 ? 'este permiso' : 'estos permisos' }}:
        </p>
        <ul class="divide-y divide-line rounded-xl border border-line bg-canvas px-3">
            @foreach ($retiro['dependientes'] as $clave)
                <li wire:key="dependiente-{{ $clave }}" class="py-2">
                    <strong>{{ $catalogo[$clave]['nombre'] }}</strong> · {{ $catalogo[$clave]['modulo'] }}
                </li>
            @endforeach
        </ul>
        <p class="text-muted">Los cambios para <strong>{{ $destino }}</strong> quedarán pendientes hasta que los guardes.</p>
    </x-confirmation-dialog>
@elseif ($confirmacion)
    @php
        $restablecer = $confirmacion === 'restablecer';
        $resumen = $restablecer ? array_fill_keys($estado['directos'], false) : $cambios;
        $catalogo = \App\Services\CatalogoPermisos::todos();
    @endphp
    <x-confirmation-dialog id="permisos" :type="$restablecer ? 'reset' : 'savePermissions'" wire:key="confirmacion-{{ $confirmacion }}">
        <p>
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
                    <span class="{{ $agregar ? 'text-(--notice-success)' : 'text-(--notice-error)' }} text-xs font-semibold">{{ $agregar ? 'Agregar' : 'Retirar' }}</span>
                </li>
            @endforeach
        </ul>
    </x-confirmation-dialog>
@endif
