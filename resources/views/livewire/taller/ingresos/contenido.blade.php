@include('livewire.taller.ingresos.avisos')

@if ($editable)
    @if ($corrigiendo)
        <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">Al guardar cambios en la hoja, imprime la nueva revisión para que la persona la firme.</p>
    @endif
    <form x-data="formWithDiscard(() => [$wire.datos, $wire.equipoId, $wire.equipoTallerId])"
        x-on:submit.prevent="$dispatch('confirm-action', { type: '{{ $corrigiendo ? 'reviseIntake' : 'issueIntake' }}', run: () => $wire.emitir() })" class="space-y-5" novalidate>
        @include('livewire.taller.ingresos.campos')

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
            <p class="text-xs text-muted"><span class="text-red-700">*</span> Campos obligatorios para emitir la hoja</p>
            <div class="flex w-full flex-wrap items-center gap-2 sm:ml-auto sm:w-auto">
                @if ($corrigiendo)
                    <button type="button" x-on:click="closeForm(() => $wire.cancelarCorreccion())" class="secondary-button grow sm:grow-0">Cancelar</button>
                @else
                    @if (auth()->user()->can($ingresoId ? 'taller.ingresos.editar' : 'taller.ingresos.crear'))
                        <button type="button" wire:click="guardarBorrador" wire:loading.attr="disabled" class="secondary-button grow sm:grow-0">
                            <x-icon name="save" class="size-4" />
                            <span wire:loading.remove wire:target="guardarBorrador">Guardar borrador</span>
                            <span wire:loading wire:target="guardarBorrador">Guardando…</span>
                        </button>
                    @endif
                @endif
                @if (auth()->user()->can('taller.ingresos.emitir') && auth()->user()->can($ingresoId ? 'taller.ingresos.editar' : 'taller.ingresos.crear'))
                    <button type="submit" wire:loading.attr="disabled" class="primary-button grow sm:grow-0">
                        <x-icon name="audit" class="size-4" />
                        {{ $corrigiendo ? 'Guardar cambios' : 'Emitir hoja de ingreso' }}
                    </button>
                @endif
            </div>
        </div>
    </form>
@else
    @include('livewire.taller.ingresos.detalle-datos')

    @if ($puedeVincular && auth()->user()->canAny(['taller.ingresos.vincular-equipo', 'taller.ingresos.dar-alta-equipo']))
        <section aria-labelledby="vincular-equipo" class="rounded-xl border border-line bg-surface p-4 sm:p-6">
            <h2 id="vincular-equipo" class="text-lg font-semibold text-ink">Vincular equipo a Inventario</h2>
            @if ($altaAnterior)
                @include('livewire.taller.ingresos.alta-ingreso')
            @else
                <p class="mt-1 text-sm text-muted">Selecciona el mismo equipo si ya tiene una ficha en Inventario o da de alta su ficha desde aquí.</p>
                @can('taller.ingresos.vincular-equipo')
                <label for="buscar-vinculo" class="mt-4 block text-sm font-medium text-ink">Buscar por número de inventario</label>
                <input id="buscar-vinculo" type="search" wire:model.live.debounce.300ms="buscarVinculo" maxlength="100" class="profile-input rounded-full mt-1 max-w-md">
                @include('livewire.taller.ingresos.resultados-equipo', ['resultados' => $resultadosVinculo, 'consulta' => $buscarVinculo, 'accion' => 'seleccionarVinculo'])
                @if ($equipoVinculo)
                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        <p class="text-sm text-ink">Equipo seleccionado <strong>{{ $equipoVinculo->numero_inventario }}</strong></p>
                        @if (auth()->user()->can('taller.ingresos.vincular-equipo'))
                            <button type="button" data-record="{{ $equipoVinculo->numero_inventario }}"
                                x-on:click="$dispatch('confirm-action', { type: 'linkEquipment', record: $el.dataset.record, run: () => $wire.vincularInventario() })" wire:loading.attr="disabled" class="secondary-button">Confirmar vínculo</button>
                        @endif
                    </div>
                @endif
                @endcan
                @if (auth()->user()->can('taller.ingresos.dar-alta-equipo'))
                    <button type="button" wire:click="abrirAlta" wire:loading.attr="disabled" class="secondary-button mt-4">Dar de alta en Inventario</button>
                @endif
            @endif
            @error('vinculo') <p role="alert" class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
        </section>
    @elseif ($equipoVinculado)
        <p class="rounded-lg border border-line bg-surface px-4 py-3 text-sm text-muted">Vinculado en Inventario al equipo <strong class="text-ink">{{ $equipoVinculado->numero_inventario }}</strong>.</p>
    @endif

    <section aria-labelledby="historial-ingreso" class="space-y-2">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 id="historial-ingreso" class="flex items-center gap-2 text-sm font-semibold"><x-icon name="history" class="size-4 text-muted" /> Historial técnico del equipo</h3>
            <p class="text-xs text-muted">{{ $historial->total() }} {{ $historial->total() === 1 ? 'registro' : 'registros' }}</p>
        </div>
        @if ($historial->isEmpty())
            <div class="rounded-xl border border-line px-4 py-6 text-center">
                <x-icon name="history" class="mx-auto text-muted" />
                <p class="mt-2 text-sm font-semibold">Sin ingresos anteriores</p>
                <p class="mt-1 text-xs text-muted">Este equipo aún no tiene otros ingresos registrados en Taller.</p>
            </div>
        @else
            @include('livewire.taller.ingresos.historial', ['historial' => $historial, 'mensajeVacio' => 'Este equipo aún no tiene otros ingresos de Taller.'])
        @endif
    </section>
@endif
