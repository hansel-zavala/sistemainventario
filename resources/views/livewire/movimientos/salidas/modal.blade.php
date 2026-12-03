@php
    $catalogos = [
        'herramienta' => $herramientas->keyBy('id'),
        'insumo' => $insumos->keyBy('id'),
        'tinta' => $tintas->keyBy('id'),
    ];
    $existenciaDisponible = static fn (string $tipo, $articulo): float => (float) match ($tipo) {
        'herramienta' => $disponiblesHerramientas[$articulo->id] ?? 0,
        'insumo' => $articulo->cantidad_actual,
        'tinta' => $articulo->botellas_completas,
    };
    $formatearCantidad = static fn (float $cantidad): string => rtrim(rtrim(number_format($cantidad, 2, '.', ''), '0'), '.');
    $totalesPorUnidad = [];
    $claseControl = 'min-h-11 w-full rounded-lg border border-slate-300 bg-surface px-3 py-2 text-sm text-ink placeholder:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent disabled:cursor-not-allowed disabled:bg-canvas disabled:text-muted aria-invalid:border-red-600';
    $claseError = 'mt-1 text-sm text-red-700';
@endphp

<dialog wire:key="modal-nueva-salida" wire:ignore.self x-data x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarSalida.click()" aria-labelledby="salida-titulo" aria-describedby="salida-descripcion"
    class="m-auto max-h-none w-[calc(100%-1.5rem)] max-w-[44rem] overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-2xl backdrop:bg-black/50 sm:w-[calc(100%-2rem)]">
    <form wire:submit="guardarSalida" class="flex max-h-[calc(100dvh-1.5rem-2px)] flex-col sm:max-h-[calc(100dvh-2rem-2px)]">
        <header class="flex shrink-0 items-start gap-3 border-b border-neutral-200 bg-surface px-4 py-4 text-neutral-900 sm:gap-4 sm:px-6 sm:py-5">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-neutral-100 text-neutral-700">
                <x-icon name="exit" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="salida-titulo" class="text-lg leading-tight font-semibold sm:text-xl">Nueva salida de inventario</h2>
                <p id="salida-descripcion" class="mt-1 text-sm text-neutral-600">Registra los artículos que serán entregados a un departamento.</p>
            </div>
            <button type="button" x-ref="cerrarSalida" wire:click="cerrarModal" wire:loading.attr="disabled" wire:target="guardarSalida"
                aria-label="Cerrar nueva salida" class="icon-button text-neutral-600 hover:bg-neutral-100 hover:text-neutral-900 focus-visible:outline-neutral-700 disabled:opacity-60">
                <x-icon name="close" class="size-4" />
            </button>
        </header>

        <div class="min-h-0 divide-y divide-neutral-200 overflow-y-auto overscroll-contain">
            <section aria-labelledby="salida-destino-titulo" class="space-y-3 px-4 py-4 sm:px-6">
                <h3 id="salida-destino-titulo" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="building" class="size-4 text-neutral-600" /> Datos de destino
                </h3>

                <div class="grid gap-x-4 gap-y-3 sm:grid-cols-2">
                    <div class="min-w-0">
                        <label for="salida-departamento" class="mb-1 block text-sm font-medium">
                            Departamento destino <span aria-hidden="true" class="text-red-700">*</span>
                        </label>
                        <select id="salida-departamento" wire:model="departamentoDestinoId" required
                            @error('departamentoDestinoId') aria-invalid="true" aria-describedby="salida-departamento-error" @enderror
                            class="{{ $claseControl }} cursor-pointer invalid:text-muted">
                            <option value="">Selecciona el departamento</option>
                            @foreach ($departamentos as $departamento)
                                <option wire:key="salida-departamento-{{ $departamento->id }}" value="{{ $departamento->id }}">
                                    {{ $departamento->nombre }}{{ $departamento->sigla ? ' ('.$departamento->sigla.')' : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('departamentoDestinoId')
                            <p id="salida-departamento-error" class="{{ $claseError }}">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="min-w-0">
                        <label for="salida-persona" class="mb-1 block text-sm font-medium">
                            Persona que recibe <span aria-hidden="true" class="text-red-700">*</span>
                        </label>
                        <input id="salida-persona" type="text" wire:model="personaRecibe" required maxlength="150" placeholder="Ej. Juan Pérez"
                            @error('personaRecibe') aria-invalid="true" aria-describedby="salida-persona-error" @enderror class="{{ $claseControl }}">
                        @error('personaRecibe')
                            <p id="salida-persona-error" class="{{ $claseError }}">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="min-w-0 sm:col-span-2">
                        <label for="salida-motivo" class="mb-1 block text-sm font-medium">
                            Motivo de la salida <span aria-hidden="true" class="text-red-700">*</span>
                        </label>
                        <input id="salida-motivo" type="text" wire:model="motivo" required maxlength="255" placeholder="Ej. Instalación de puntos de red en Catastro"
                            @error('motivo') aria-invalid="true" aria-describedby="salida-motivo-error" @enderror class="{{ $claseControl }}">
                        @error('motivo')
                            <p id="salida-motivo-error" class="{{ $claseError }}">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </section>

            <section aria-labelledby="salida-articulos-titulo" class="space-y-3 px-4 py-4 sm:px-6">
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                    <h3 id="salida-articulos-titulo" class="text-base font-semibold">Artículos entregados</h3>
                    <button type="button" wire:click="agregarDetalle" wire:loading.attr="disabled" wire:target="agregarDetalle, eliminarDetalle, guardarSalida"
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
                        $unidadSingular = $esTinta ? 'Botella' : $unidad?->nombre_singular;
                        $unidadPlural = $esTinta ? 'Botellas' : $unidad?->nombre_plural;
                        $existencia = $articulo ? $formatearCantidad($existenciaDisponible($tipo, $articulo)) : null;
                        $cantidad = $detalle['cantidad'] ?? '';
                        $paso = ! $esTinta && ($unidad?->permite_decimales ?? true) ? '0.01' : '1';
                        $fila = 'salida-articulo-'.$indice;
                        $descripcionCantidad = implode(' ', array_filter([
                            $esTinta ? $fila.'-cantidad-ayuda' : '',
                            $errors->has("detalles.$indice.cantidad") ? $fila.'-cantidad-error' : '',
                        ]));

                        if ($articulo && $unidadPlural && is_numeric($cantidad) && $cantidad > 0) {
                            $totalesPorUnidad[$unidadPlural] ??= ['singular' => $unidadSingular, 'cantidad' => 0];
                            $totalesPorUnidad[$unidadPlural]['cantidad'] += $cantidad;
                        }
                    @endphp

                    <div wire:key="{{ $fila }}" role="group" aria-labelledby="{{ $fila }}-titulo" class="overflow-hidden rounded-xl border border-line">
                        <div class="flex min-h-11 items-center justify-between gap-2 border-b border-line bg-canvas px-3 sm:px-4">
                            <h4 id="{{ $fila }}-titulo" class="flex min-w-0 items-center gap-2 text-sm font-semibold">
                                <x-icon name="inventory" class="size-4 text-accent" /> Artículo {{ $loop->iteration }}
                            </h4>
                            @if (count($detalles) > 1)
                                <button type="button" wire:click="eliminarDetalle({{ $indice }})" wire:loading.attr="disabled"
                                    wire:target="agregarDetalle, eliminarDetalle, guardarSalida" aria-label="Quitar artículo {{ $loop->iteration }}"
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
                                    @foreach ($types as $valor => $etiqueta)
                                        <option wire:key="{{ $fila }}-tipo-{{ $valor }}" value="{{ $valor }}">{{ $etiqueta }}</option>
                                    @endforeach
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
                                    wire:model.live="detalles.{{ $indice }}.item_id" required @disabled(! isset($catalogos[$tipo]))
                                    @error("detalles.$indice.item_id") aria-invalid="true" aria-describedby="{{ $fila }}-item-error" @enderror
                                    class="{{ $claseControl }} cursor-pointer invalid:text-muted">
                                    <option value="">{{ $tipo === '' ? 'Selecciona primero el tipo' : 'Selecciona el artículo' }}</option>
                                    @foreach ($opciones as $opcion)
                                        <option wire:key="{{ $fila }}-{{ $tipo }}-{{ $opcion->id }}" value="{{ $opcion->id }}">
                                            {{ $opcion->nombre }}
                                            @if ($esTinta)
                                                — {{ $opcion->color }}
                                                @if ($opcion->marca) — {{ $opcion->marca->nombre }} @endif
                                                — {{ $opcion->botellas_completas }} bot.
                                            @else
                                                — Disponible: {{ $formatearCantidad($existenciaDisponible($tipo, $opcion)) }}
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
                                    {{ $esTinta ? 'Botellas a retirar' : 'Cantidad de salida' }} <span aria-hidden="true" class="text-red-700">*</span>
                                </label>
                                <input id="{{ $fila }}-cantidad" type="number" min="{{ $paso }}" step="{{ $paso }}"
                                    wire:model.live.blur="detalles.{{ $indice }}.cantidad" required placeholder="Ej. 5"
                                    @error("detalles.$indice.cantidad") aria-invalid="true" @enderror
                                    @if ($descripcionCantidad !== '') aria-describedby="{{ $descripcionCantidad }}" @endif
                                    class="{{ $claseControl }} tabular-nums">
                                @if ($esTinta)
                                    <p id="{{ $fila }}-cantidad-ayuda" class="mt-1 text-xs text-muted">Solo se pueden retirar botellas completas.</p>
                                @endif
                                @error("detalles.$indice.cantidad")
                                    <p id="{{ $fila }}-cantidad-error" class="{{ $claseError }}">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="min-w-0">
                                <label for="{{ $fila }}-existencia" class="mb-1 block text-sm font-medium">Existencia disponible</label>
                                <output id="{{ $fila }}-existencia" for="{{ $fila }}-item"
                                    class="flex min-h-11 items-center gap-2 rounded-lg border border-line bg-canvas px-3 py-2 text-sm tabular-nums {{ $articulo ? 'font-medium text-ink' : 'text-muted' }}">
                                    <x-icon name="inventory" class="size-4 text-muted" />
                                    @if ($existencia !== null)
                                        {{ trim($existencia.' '.mb_strtolower(($existencia === '1' ? $unidadSingular : $unidadPlural) ?? '')) }}
                                    @else
                                        Selecciona un artículo
                                    @endif
                                </output>
                            </div>
                        </div>
                    </div>
                @endforeach

                <dl aria-label="Resumen de la salida" aria-live="polite" class="grid grid-cols-[auto_1fr] items-start gap-4 rounded-lg bg-accent-soft px-3 py-3 text-sm sm:px-4">
                    <div>
                        <dt class="text-xs text-muted">Artículos en la salida</dt>
                        <dd class="mt-0.5 font-semibold tabular-nums">{{ count($detalles) }}</dd>
                    </div>
                    <div class="min-w-0 text-right">
                        <dt class="text-xs text-muted">Cantidades de salida</dt>
                        <dd class="mt-0.5 flex flex-wrap justify-end gap-x-3 font-semibold wrap-anywhere tabular-nums">
                            @forelse ($totalesPorUnidad as $nombre => $total)
                                @php($totalFormateado = $formatearCantidad($total['cantidad']))
                                <span wire:key="salida-total-{{ $nombre }}">{{ $totalFormateado }} {{ mb_strtolower($totalFormateado === '1' ? $total['singular'] : $nombre) }}</span>
                            @empty
                                0
                            @endforelse
                        </dd>
                    </div>
                </dl>
            </section>

            <div class="px-4 py-4 sm:px-6">
                <label for="salida-observaciones" class="mb-2 flex flex-wrap items-center gap-x-2 text-sm font-semibold">
                    <x-icon name="audit" class="size-4 text-muted" /> Observaciones <span class="text-xs font-normal text-muted">Opcional</span>
                </label>
                <textarea id="salida-observaciones" wire:model="observaciones" rows="2" maxlength="2000"
                    placeholder="Ej. Material entregado para uso del Departamento de Informática."
                    @error('observaciones') aria-invalid="true" aria-describedby="salida-observaciones-error" @enderror
                    class="{{ $claseControl }} block resize-y"></textarea>
                @error('observaciones')
                    <p id="salida-observaciones-error" class="{{ $claseError }}">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <footer class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-line bg-surface px-4 py-3 sm:px-6 sm:py-4">
            <p class="text-xs text-muted"><span aria-hidden="true" class="text-red-700">*</span> Campos obligatorios</p>
            <div class="ml-auto flex w-full flex-wrap gap-2 sm:w-auto">
                <button type="button" wire:click="cerrarModal" wire:loading.attr="disabled" wire:target="guardarSalida"
                    class="secondary-button grow disabled:opacity-60 sm:grow-0">Cancelar</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="guardarSalida, agregarDetalle, eliminarDetalle" class="primary-button grow sm:grow-0">
                    <x-icon name="save" class="size-4" />
                    <span wire:loading.remove wire:target="guardarSalida">Registrar salida</span>
                    <span wire:loading wire:target="guardarSalida">Registrando…</span>
                </button>
            </div>
        </footer>
    </form>
</dialog>
