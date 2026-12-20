@php
    $catalogos = [
        'herramienta' => $herramientas->keyBy('id'),
        'insumo' => $insumos->keyBy('id'),
        'tinta' => $tintas->keyBy('id'),
    ];
    $totalesPorUnidad = [];
    $claseControl = 'min-h-11 w-full rounded-full border border-field-border bg-surface px-3 py-2 text-sm text-ink placeholder:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:cursor-not-allowed disabled:bg-field-disabled disabled:text-muted aria-invalid:border-red-600';
    $claseSelector = $claseControl.' truncate pr-9 pl-4';
    $claseError = 'mt-1 text-sm text-red-700';
@endphp

<dialog wire:key="modal-nueva-entrada" wire:ignore.self x-data="movementForm(() => [$wire.detalles, $wire.observaciones])"
    x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarEntrada.click()" aria-labelledby="entrada-titulo" aria-describedby="entrada-descripcion"
    class="m-auto max-h-none w-[calc(100%-1.5rem)] max-w-[44rem] overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-2xl backdrop:bg-overlay sm:w-[calc(100%-2rem)]">
    <form x-on:submit.prevent="$dispatch('confirm-action', { type: 'stockIn', run: () => $wire.guardarEntrada() })" class="flex max-h-[calc(100dvh-1.5rem-2px)] flex-col sm:max-h-[calc(100dvh-2rem-2px)]">
        <header class="flex shrink-0 items-start gap-3 border-b border-line bg-surface px-4 py-4 text-ink sm:gap-4 sm:px-6 sm:py-5">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-canvas text-ink">
                <x-icon name="entry" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="entrada-titulo" class="text-lg leading-tight font-semibold sm:text-xl">Nueva entrada de inventario</h2>
                <p id="entrada-descripcion" class="mt-1 text-sm text-muted">Registra varios artículos recibidos en una sola operación.</p>
            </div>
            <button type="button" x-ref="cerrarEntrada" x-on:click="closeForm()" wire:loading.attr="disabled" wire:target="guardarEntrada"
                aria-label="Cerrar nueva entrada" class="icon-button rounded-full text-muted hover:bg-canvas hover:text-ink focus-visible:outline-focus disabled:opacity-60">
                <x-icon name="close" class="size-4" />
            </button>
        </header>

        <div class="min-h-0 space-y-5 overflow-y-auto overscroll-contain px-4 py-5 sm:px-6">
            <section aria-labelledby="entrada-articulos-titulo" class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                    <h3 id="entrada-articulos-titulo" class="text-base font-semibold">Artículos recibidos</h3>
                    @if (auth()->user()->can('movimientos.entradas.registrar'))
                        <button type="button" wire:click="agregarDetalle" wire:loading.attr="disabled" wire:target="agregarDetalle, eliminarDetalle, guardarEntrada"
                            class="secondary-button rounded-full border-accent/25 text-accent-ink hover:bg-accent-soft disabled:cursor-not-allowed disabled:opacity-60">
                            <x-icon name="plus" class="size-4" /> Agregar artículo
                        </button>
                    @endif
                </div>

                @error('detalles')
                    <p role="alert" class="{{ $claseError }}">{{ $message }}</p>
                @enderror

                @foreach ($detalles as $indice => $detalle)
                    @php
                        $tipo = $detalle['tipo_item'] ?? '';
                        $tipo = is_string($tipo) ? $tipo : '';
                        $esTinta = $tipo === 'tinta';
                        $opciones = $catalogos[$tipo] ?? collect();
                        $opcionesArticulo = $esTinta
                            ? $opciones->map(fn ($tinta) => $tinta->nombre.' — '.$tinta->color.($tinta->marca ? ' — '.$tinta->marca->nombre : ''))
                            : $opciones->pluck('nombre', 'id');
                        $itemId = $detalle['item_id'] ?? null;
                        $articulo = is_int($itemId) || is_string($itemId) ? $opciones->get($itemId) : null;
                        $unidad = $esTinta ? null : $articulo?->unidadMedida;
                        $nombreUnidad = $articulo ? ($esTinta ? 'Botellas' : $unidad?->nombre_plural) : null;
                        $cantidad = $detalle['cantidad'] ?? '';
                        $permiteDecimales = ! $esTinta && ($unidad?->permite_decimales ?? true);
                        $fila = 'entrada-articulo-'.$indice;
                        $descripcionCantidad = implode(' ', array_filter([
                            $esTinta ? $fila.'-cantidad-ayuda' : '',
                            $errors->has("detalles.$indice.cantidad") ? $fila.'-cantidad-error' : '',
                        ]));

                        if ($nombreUnidad && is_numeric($cantidad) && $cantidad > 0) {
                            $totalesPorUnidad[$nombreUnidad] ??= [
                                'singular' => $esTinta ? 'Botella' : $unidad->nombre_singular,
                                'cantidad' => 0,
                            ];
                            $totalesPorUnidad[$nombreUnidad]['cantidad'] += $cantidad;
                        }
                    @endphp

                    <div wire:key="{{ $fila }}" role="group" aria-labelledby="{{ $fila }}-titulo"
                        class="overflow-hidden rounded-xl border border-line">
                        <div class="flex min-h-11 items-center justify-between gap-2 border-b border-line bg-canvas px-3 sm:px-4">
                            <h4 id="{{ $fila }}-titulo" class="flex min-w-0 items-center gap-2 text-sm font-semibold">
                                <x-icon name="inventory" class="size-4 text-accent-ink" /> Artículo {{ $loop->iteration }}
                            </h4>

                            @if (count($detalles) > 1)
                                @if (auth()->user()->can('movimientos.entradas.registrar'))
                                    <button type="button" wire:click="eliminarDetalle({{ $indice }})" wire:loading.attr="disabled"
                                        wire:target="agregarDetalle, eliminarDetalle, guardarEntrada" aria-label="Quitar artículo {{ $loop->iteration }}"
                                        class="min-h-10 shrink-0 cursor-pointer rounded-lg px-2 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-60">
                                        Quitar
                                    </button>
                                @endif
                            @endif
                        </div>

                        <div class="grid gap-x-4 gap-y-3 p-3 sm:grid-cols-2 sm:p-4">
                            <div class="min-w-0">
                                <label for="{{ $fila }}-tipo" class="mb-1 block text-sm font-medium">
                                    Tipo <span aria-hidden="true" class="text-red-700">*</span>
                                </label>
                                <x-searchable-select id="{{ $fila }}-tipo" label="Tipo" model="detalles.{{ $indice }}.tipo_item"
                                    :options="\App\Services\Movimientos\MovimientosTable::TYPES" placeholder="Selecciona el tipo"
                                    :catalog="true" :required="true" :input-class="$claseSelector"
                                    :error-id="$errors->has('detalles.'.$indice.'.tipo_item') ? $fila.'-tipo-error' : null" />
                                @error("detalles.$indice.tipo_item")
                                    <p id="{{ $fila }}-tipo-error" class="{{ $claseError }}">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="min-w-0">
                                <label for="{{ $fila }}-item" class="mb-1 block text-sm font-medium">
                                    Artículo <span aria-hidden="true" class="text-red-700">*</span>
                                </label>
                                <x-searchable-select id="{{ $fila }}-item" wire:key="{{ $fila }}-item-{{ $tipo }}"
                                    label="Artículo" model="detalles.{{ $indice }}.item_id" :options="$opcionesArticulo"
                                    :placeholder="$tipo === '' ? 'Selecciona primero el tipo' : 'Selecciona el artículo'"
                                    :catalog="true" :required="true" :disabled="$tipo === ''" :input-class="$claseSelector"
                                    :error-id="$errors->has('detalles.'.$indice.'.item_id') ? $fila.'-item-error' : null" />
                                @error("detalles.$indice.item_id")
                                    <p id="{{ $fila }}-item-error" class="{{ $claseError }}">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="min-w-0">
                                <label for="{{ $fila }}-cantidad" class="mb-1 block text-sm font-medium">
                                    {{ $esTinta ? 'Botellas recibidas' : 'Cantidad recibida' }} <span aria-hidden="true" class="text-red-700">*</span>
                                </label>
                                <input id="{{ $fila }}-cantidad" type="number" min="{{ $permiteDecimales ? '0.01' : '1' }}"
                                    step="{{ $permiteDecimales ? '0.01' : '1' }}" wire:model.live.debounce.350ms="detalles.{{ $indice }}.cantidad" required placeholder="Ej. 10"
                                    @error("detalles.$indice.cantidad") aria-invalid="true" @enderror
                                    @if ($descripcionCantidad !== '') aria-describedby="{{ $descripcionCantidad }}" @endif
                                    class="{{ $claseControl }} tabular-nums">
                                @if ($esTinta)
                                    <p id="{{ $fila }}-cantidad-ayuda" class="mt-1 text-xs text-muted">Registra únicamente botellas completas.</p>
                                @endif
                                @error("detalles.$indice.cantidad")
                                    <p id="{{ $fila }}-cantidad-error" class="{{ $claseError }}">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="min-w-0">
                                <label for="{{ $fila }}-unidad" class="mb-1 block text-sm font-medium">Unidad de medida</label>
                                <output id="{{ $fila }}-unidad" for="{{ $fila }}-item"
                                    class="flex min-h-11 items-center gap-2 rounded-full border border-line bg-canvas px-3 py-2 text-sm {{ $nombreUnidad ? 'text-ink' : 'text-muted' }}">
                                    <x-icon name="ruler" class="size-4 text-muted" /> {{ $nombreUnidad ?? 'Según el artículo' }}
                                </output>
                            </div>
                        </div>
                    </div>
                @endforeach

                <dl aria-label="Resumen de la entrada" aria-live="polite" class="grid grid-cols-[auto_1fr] items-start gap-4 rounded-lg bg-accent-soft px-3 py-3 text-sm sm:px-4">
                    <div>
                        <dt class="text-xs text-muted">Artículos en la entrada</dt>
                        <dd class="mt-0.5 font-semibold tabular-nums">{{ count($detalles) }}</dd>
                    </div>
                    <div class="min-w-0 text-right">
                        <dt class="text-xs text-muted">Cantidades recibidas</dt>
                        <dd class="mt-0.5 flex flex-wrap justify-end gap-x-3 font-semibold wrap-anywhere tabular-nums">
                            @forelse ($totalesPorUnidad as $nombre => $total)
                                @php($totalFormateado = rtrim(rtrim(number_format($total['cantidad'], 2, '.', ''), '0'), '.'))
                                <span wire:key="entrada-total-{{ $nombre }}">{{ $totalFormateado }} {{ mb_strtolower($totalFormateado === '1' ? $total['singular'] : $nombre) }}</span>
                            @empty
                                0
                            @endforelse
                        </dd>
                    </div>
                </dl>
            </section>

            <div>
                <label for="entrada-observaciones" class="mb-2 flex flex-wrap items-center gap-x-2 text-sm font-semibold">
                    <x-icon name="audit" class="size-4 text-muted" /> Observaciones <span class="text-xs font-normal text-muted">Opcional</span>
                </label>
                <textarea id="entrada-observaciones" wire:model="observaciones" rows="2" maxlength="2000"
                    placeholder="Ej. Material recibido para el Departamento de Informática."
                    @error('observaciones') aria-invalid="true" aria-describedby="entrada-observaciones-error" @enderror
                    class="{{ $claseControl }} rounded-lg block resize-y"></textarea>
                @error('observaciones')
                    <p id="entrada-observaciones-error" class="{{ $claseError }}">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <footer class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-line bg-surface px-4 py-3 sm:px-6 sm:py-4">
            <p class="text-xs text-muted"><span aria-hidden="true" class="text-red-700">*</span> Campos obligatorios</p>
            <div class="ml-auto flex w-full flex-wrap gap-2 sm:w-auto">
                <button type="button" x-on:click="closeForm()" wire:loading.attr="disabled" wire:target="guardarEntrada"
                    class="secondary-button rounded-full grow disabled:opacity-60 sm:grow-0">Cancelar</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="guardarEntrada, agregarDetalle, eliminarDetalle" class="primary-button rounded-full grow sm:grow-0">
                    <x-icon name="save" class="size-4" />
                    <span wire:loading.remove wire:target="guardarEntrada">Registrar entrada</span>
                    <span wire:loading wire:target="guardarEntrada">Registrando…</span>
                </button>
            </div>
        </footer>
    </form>
</dialog>
