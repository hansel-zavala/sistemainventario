@php
    $catalogos = [
        'herramienta' => $herramientas->keyBy('id'),
        'insumo' => $insumos->keyBy('id'),
        'tinta' => $tintas->keyBy('id'),
    ];
    $totalesPorUnidad = [];
    $claseControl = 'min-h-11 w-full rounded-lg border border-slate-300 bg-surface px-3 py-2 text-sm text-ink placeholder:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent disabled:cursor-not-allowed disabled:bg-canvas disabled:text-muted aria-invalid:border-red-600';
    $claseError = 'mt-1 text-sm text-red-700';
@endphp

<dialog wire:key="modal-nueva-entrada" wire:ignore.self x-data x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarEntrada.click()" aria-labelledby="entrada-titulo" aria-describedby="entrada-descripcion"
    class="m-auto max-h-none w-[calc(100%-1.5rem)] max-w-[44rem] overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-2xl backdrop:bg-black/50 sm:w-[calc(100%-2rem)]">
    <form wire:submit="guardarEntrada" class="flex max-h-[calc(100dvh-1.5rem-2px)] flex-col sm:max-h-[calc(100dvh-2rem-2px)]">
        <header class="flex shrink-0 items-start gap-3 border-b border-neutral-200 bg-surface px-4 py-4 text-neutral-900 sm:gap-4 sm:px-6 sm:py-5">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-neutral-100 text-neutral-700">
                <x-icon name="entry" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="entrada-titulo" class="text-lg leading-tight font-semibold sm:text-xl">Nueva entrada de inventario</h2>
                <p id="entrada-descripcion" class="mt-1 text-sm text-neutral-600">Registra varios artículos recibidos en una sola operación.</p>
            </div>
            <button type="button" x-ref="cerrarEntrada" wire:click="cerrarModal" wire:loading.attr="disabled" wire:target="guardarEntrada"
                aria-label="Cerrar nueva entrada" class="icon-button text-neutral-600 hover:bg-neutral-100 hover:text-neutral-900 focus-visible:outline-neutral-700 disabled:opacity-60">
                <x-icon name="close" class="size-4" />
            </button>
        </header>

        <div class="min-h-0 space-y-5 overflow-y-auto overscroll-contain px-4 py-5 sm:px-6">
            <section aria-labelledby="entrada-articulos-titulo" class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                    <h3 id="entrada-articulos-titulo" class="text-base font-semibold">Artículos recibidos</h3>
                    <button type="button" wire:click="agregarDetalle" wire:loading.attr="disabled" wire:target="agregarDetalle, eliminarDetalle, guardarEntrada"
                        class="secondary-button border-accent/25 text-accent hover:bg-accent-soft disabled:cursor-not-allowed disabled:opacity-60">
                        <x-icon name="plus" class="size-4" /> Agregar artículo
                    </button>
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
                                <x-icon name="inventory" class="size-4 text-accent" /> Artículo {{ $loop->iteration }}
                            </h4>

                            @if (count($detalles) > 1)
                                <button type="button" wire:click="eliminarDetalle({{ $indice }})" wire:loading.attr="disabled"
                                    wire:target="agregarDetalle, eliminarDetalle, guardarEntrada" aria-label="Quitar artículo {{ $loop->iteration }}"
                                    class="min-h-10 shrink-0 cursor-pointer rounded-lg px-2 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-60">
                                    Quitar
                                </button>
                            @endif
                        </div>

                        <div class="grid gap-x-4 gap-y-3 p-3 sm:grid-cols-2 sm:p-4">
                            <div class="min-w-0">
                                <label for="{{ $fila }}-tipo" class="mb-1 block text-sm font-medium">
                                    Tipo <span aria-hidden="true" class="text-red-700">*</span>
                                </label>
                                <select id="{{ $fila }}-tipo" wire:model.live="detalles.{{ $indice }}.tipo_item" required
                                    @error("detalles.$indice.tipo_item") aria-invalid="true" aria-describedby="{{ $fila }}-tipo-error" @enderror
                                    class="{{ $claseControl }} cursor-pointer invalid:text-muted">
                                    <option value="">Selecciona el tipo</option>
                                    <option value="herramienta">Herramienta</option>
                                    <option value="insumo">Insumo</option>
                                    <option value="tinta">Tinta</option>
                                </select>
                                @error("detalles.$indice.tipo_item")
                                    <p id="{{ $fila }}-tipo-error" class="{{ $claseError }}">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="min-w-0">
                                <label for="{{ $fila }}-item" class="mb-1 block text-sm font-medium">
                                    Artículo <span aria-hidden="true" class="text-red-700">*</span>
                                </label>
                                <select id="{{ $fila }}-item" wire:key="{{ $fila }}-item-{{ $tipo }}"
                                    wire:model.live="detalles.{{ $indice }}.item_id" required @disabled($tipo === '')
                                    @error("detalles.$indice.item_id") aria-invalid="true" aria-describedby="{{ $fila }}-item-error" @enderror
                                    class="{{ $claseControl }} cursor-pointer invalid:text-muted">
                                    <option value="">{{ $tipo === '' ? 'Selecciona primero el tipo' : 'Selecciona el artículo' }}</option>
                                    @foreach ($opciones as $opcion)
                                        <option wire:key="{{ $fila }}-{{ $tipo }}-{{ $opcion->id }}" value="{{ $opcion->id }}">
                                            {{ $opcion->nombre }}
                                            @if ($esTinta)
                                                — {{ $opcion->color }}
                                                @if ($opcion->marca) — {{ $opcion->marca->nombre }} @endif
                                            @endif
                                        </option>
                                    @endforeach
                                </select>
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
                                    class="flex min-h-11 items-center gap-2 rounded-lg border border-line bg-canvas px-3 py-2 text-sm {{ $nombreUnidad ? 'text-ink' : 'text-muted' }}">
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
                    class="{{ $claseControl }} block resize-y"></textarea>
                @error('observaciones')
                    <p id="entrada-observaciones-error" class="{{ $claseError }}">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <footer class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-line bg-surface px-4 py-3 sm:px-6 sm:py-4">
            <p class="text-xs text-muted"><span aria-hidden="true" class="text-red-700">*</span> Campos obligatorios</p>
            <div class="ml-auto flex w-full flex-wrap gap-2 sm:w-auto">
                <button type="button" wire:click="cerrarModal" wire:loading.attr="disabled" wire:target="guardarEntrada"
                    class="secondary-button grow disabled:opacity-60 sm:grow-0">Cancelar</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="guardarEntrada, agregarDetalle, eliminarDetalle" class="primary-button grow sm:grow-0">
                    <x-icon name="save" class="size-4" />
                    <span wire:loading.remove wire:target="guardarEntrada">Registrar entrada</span>
                    <span wire:loading wire:target="guardarEntrada">Registrando…</span>
                </button>
            </div>
        </footer>
    </form>
</dialog>
