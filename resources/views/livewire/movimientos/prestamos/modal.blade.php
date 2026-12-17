@php
    $catalogos = [
        'herramienta_individual' => $herramientasIndividuales->keyBy('id'),
        'herramienta_cantidad' => $herramientasCantidad->keyBy('id'),
        'equipo' => $equipos->keyBy('id'),
    ];
    $opcionesTipo = [
        'herramienta_individual' => 'Herramienta individual',
        'herramienta_cantidad' => 'Herramienta por cantidad',
        'equipo' => 'Equipo tecnológico',
    ];
    $formatearCantidad = static fn (float $cantidad): string => rtrim(rtrim(number_format($cantidad, 2, '.', ''), '0'), '.');
    $totalesPorUnidad = [];
    $clasesCampo = 'min-h-11 min-w-0 w-full border border-field-border bg-surface px-3 py-2 text-sm text-ink placeholder:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:cursor-not-allowed disabled:bg-field-disabled disabled:text-muted aria-invalid:border-red-600';
    $claseControl = $clasesCampo.' rounded-lg';
    $claseSelector = $clasesCampo.' truncate rounded-full pr-9 pl-4';
    $claseError = 'mt-1 text-sm text-red-700';
@endphp

<dialog wire:key="modal-nuevo-prestamo" wire:ignore.self x-data="movementForm(() => [$wire.activosSeleccionados, $wire.departamentoDestinoId, $wire.personaRecibe, $wire.fechaPrevistaDevolucion, $wire.observaciones])"
    x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarPrestamo.click()" aria-labelledby="prestamo-titulo" aria-describedby="prestamo-descripcion"
    class="m-auto max-h-none w-[calc(100%-1.5rem)] max-w-[44rem] overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-2xl backdrop:bg-overlay sm:w-[calc(100%-2rem)]">
    <form x-on:submit.prevent="$dispatch('confirm-action', { type: 'reserve', run: () => $wire.guardarPrestamo() })" class="flex max-h-[calc(100dvh-1.5rem-2px)] flex-col sm:max-h-[calc(100dvh-2rem-2px)]">
        <header class="flex shrink-0 items-start gap-3 border-b border-line bg-surface px-4 py-4 text-ink sm:gap-4 sm:px-6 sm:py-5">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-canvas text-ink">
                <x-icon name="loan" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="prestamo-titulo" class="text-lg leading-tight font-semibold sm:text-xl">Nuevo préstamo de activos</h2>
                <p id="prestamo-descripcion" class="mt-1 text-sm text-muted">Registra la entrega temporal de herramientas y equipos.</p>
            </div>
            <button type="button" x-ref="cerrarPrestamo" x-on:click="closeForm()" wire:loading.attr="disabled" wire:target="guardarPrestamo"
                aria-label="Cerrar nuevo préstamo" class="icon-button rounded-full text-muted hover:bg-canvas hover:text-ink focus-visible:outline-focus disabled:opacity-60">
                <x-icon name="close" class="size-4" />
            </button>
        </header>

        <div class="min-h-0 divide-y divide-line overflow-y-auto overscroll-contain">
            <section aria-labelledby="prestamo-datos-titulo" class="space-y-3 px-4 py-4 sm:px-6">
                <h3 id="prestamo-datos-titulo" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="audit" class="size-4 text-muted" /> Datos del préstamo
                </h3>

                <div class="grid gap-x-4 gap-y-3 sm:grid-cols-2"
                    x-data="{ fecha: $wire.fechaPrevistaDevolucion.split('T')[0], hora: $wire.fechaPrevistaDevolucion.split('T')[1] ?? '' }"
                    x-effect="$wire.fechaPrevistaDevolucion = fecha && hora ? fecha + 'T' + hora : ''">
                    <div class="min-w-0">
                        <label for="prestamo-departamento" class="mb-1 block text-sm font-medium">
                            Departamento destino <span aria-hidden="true" class="text-red-700">*</span>
                        </label>
                        <x-searchable-select id="prestamo-departamento" label="Departamento destino" model="departamentoDestinoId"
                            :options="$departamentos->pluck('nombre', 'id')" placeholder="Selecciona el departamento"
                            :catalog="true" :required="true" :live="false" :input-class="$claseSelector"
                            :error-id="$errors->has('departamentoDestinoId') ? 'prestamo-departamento-error' : null" />
                        @error('departamentoDestinoId')
                            <p id="prestamo-departamento-error" class="{{ $claseError }}">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="min-w-0">
                        <label for="prestamo-persona" class="mb-1 block text-sm font-medium">
                            Persona que recibe <span aria-hidden="true" class="text-red-700">*</span>
                        </label>
                        <input id="prestamo-persona" type="text" wire:model="personaRecibe" required maxlength="150" placeholder="Nombre de la persona responsable"
                            @error('personaRecibe') aria-invalid="true" aria-describedby="prestamo-persona-error" @enderror class="{{ $claseControl }}">
                        @error('personaRecibe')
                            <p id="prestamo-persona-error" class="{{ $claseError }}">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="min-w-0">
                        <label for="prestamo-fecha" class="mb-1 block text-sm font-medium">
                            Fecha prevista de devolución <span aria-hidden="true" class="text-red-700">*</span>
                        </label>
                        <input id="prestamo-fecha" type="date" x-model="fecha" required
                            @error('fechaPrevistaDevolucion') aria-invalid="true" aria-describedby="prestamo-devolucion-error" @enderror
                            class="{{ $claseControl }} invalid:text-muted">
                    </div>

                    <div class="min-w-0">
                        <label for="prestamo-hora" class="mb-1 block text-sm font-medium">
                            Hora prevista de devolución <span aria-hidden="true" class="text-red-700">*</span>
                        </label>
                        <input id="prestamo-hora" type="time" x-model="hora" required
                            @error('fechaPrevistaDevolucion') aria-invalid="true" aria-describedby="prestamo-devolucion-error" @enderror
                            class="{{ $claseControl }} invalid:text-muted">
                    </div>

                    @error('fechaPrevistaDevolucion')
                        <p id="prestamo-devolucion-error" class="{{ $claseError }} sm:col-span-2">{{ $message }}</p>
                    @enderror
                </div>
            </section>

            <section aria-labelledby="prestamo-activos-titulo" class="space-y-3 px-4 py-4 sm:px-6">
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                    <h3 id="prestamo-activos-titulo" class="text-base font-semibold">Activos prestados</h3>
                    @if (auth()->user()->can('movimientos.prestamos.registrar'))
                        <button type="button" wire:click="agregarActivo" wire:loading.attr="disabled" wire:target="agregarActivo, eliminarActivo, guardarPrestamo"
                            class="secondary-button border-accent/25 text-accent-ink hover:bg-accent-soft disabled:cursor-not-allowed disabled:opacity-60">
                            <x-icon name="plus" class="size-4" /> Agregar activo
                        </button>
                    @endif
                </div>

                @if ($informaticaId === null)
                    <p class="rounded-lg bg-amber-100 px-3 py-2 text-sm text-amber-800" role="status">
                        Para prestar equipos debe haber un único departamento activo llamado Informática o Departamento de Informática.
                    </p>
                @else
                    <p class="text-sm text-muted">Solo se muestran equipos disponibles de Informática.</p>
                @endif

                @error('activosSeleccionados')
                    <p role="alert" class="{{ $claseError }}">{{ $message }}</p>
                @enderror

                @foreach ($activosSeleccionados as $indice => $activo)
                    @php
                        $tipo = $activo['tipo'] ?? '';
                        $tipo = is_string($tipo) ? $tipo : '';
                        $opciones = $catalogos[$tipo] ?? collect();
                        $opcionesActivo = $opciones->map(fn ($opcion) => match ($tipo) {
                            'equipo' => ($opcion->tipoEquipo?->nombre ?? 'Equipo').' — '
                                .trim($opcion->marca?->nombre.' '.$opcion->modelo).' — '.$opcion->numero_inventario,
                            'herramienta_cantidad' => $opcion->nombre.' — Disponible: '
                                .trim($formatearCantidad($disponiblesCantidad[$opcion->id]).' '.$opcion->unidadMedida?->nombre_plural),
                            default => $opcion->nombre.' — '.$opcion->codigo_interno,
                        });
                        $itemId = $activo['item_id'] ?? null;
                        $seleccion = is_int($itemId) || is_string($itemId) ? $opciones->get($itemId) : null;
                        $esPorCantidad = $tipo === 'herramienta_cantidad';
                        $unidad = $esPorCantidad ? $seleccion?->unidadMedida : null;
                        $unidadSingular = $unidad?->nombre_singular ?? 'Unidad';
                        $unidadPlural = $unidad?->nombre_plural ?? 'Unidades';
                        $paso = ($unidad?->permite_decimales ?? true) ? '0.01' : '1';
                        $disponibilidad = $seleccion ? $formatearCantidad($esPorCantidad ? ($disponiblesCantidad[$seleccion->id] ?? 0) : 1) : null;
                        $cantidad = $esPorCantidad ? ($activo['cantidad'] ?? '') : '1';
                        $fila = 'prestamo-activo-'.$indice;
                        $descripcionCantidad = implode(' ', array_filter([
                            $seleccion && ! $esPorCantidad ? $fila.'-cantidad-ayuda' : '',
                            $errors->has("activosSeleccionados.$indice.cantidad") ? $fila.'-cantidad-error' : '',
                        ]));

                        if (is_numeric($cantidad) && $cantidad > 0) {
                            $totalesPorUnidad[$unidadPlural] ??= ['singular' => $unidadSingular, 'cantidad' => 0];
                            $totalesPorUnidad[$unidadPlural]['cantidad'] += $cantidad;
                        }
                    @endphp

                    <div wire:key="{{ $fila }}" role="group" aria-labelledby="{{ $fila }}-titulo" class="overflow-hidden rounded-xl border border-line">
                        <div class="flex min-h-11 items-center justify-between gap-2 border-b border-line bg-canvas px-3 sm:px-4">
                            <h4 id="{{ $fila }}-titulo" class="flex min-w-0 items-center gap-2 text-sm font-semibold">
                                <x-icon name="inventory" class="size-4 text-accent-ink" /> Activo {{ $loop->iteration }}
                            </h4>
                            @if (count($activosSeleccionados) > 1)
                                @if (auth()->user()->can('movimientos.prestamos.registrar'))
                                    <button type="button" wire:click="eliminarActivo({{ $indice }})" wire:loading.attr="disabled"
                                        wire:target="agregarActivo, eliminarActivo, guardarPrestamo" aria-label="Quitar activo {{ $loop->iteration }}"
                                        class="min-h-10 shrink-0 cursor-pointer rounded-lg px-2 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-60">
                                        Quitar
                                    </button>
                                @endif
                            @endif
                        </div>

                        <div class="grid gap-x-4 gap-y-3 p-3 sm:grid-cols-2 sm:p-4">
                            <div class="min-w-0">
                                <label for="{{ $fila }}-tipo" class="mb-1 block text-sm font-medium">
                                    Tipo de activo <span aria-hidden="true" class="text-red-700">*</span>
                                </label>
                                <x-searchable-select id="{{ $fila }}-tipo" label="Tipo de activo" model="activosSeleccionados.{{ $indice }}.tipo"
                                    :options="$opcionesTipo" placeholder="Selecciona el tipo"
                                    :catalog="true" :required="true" :input-class="$claseSelector"
                                    :error-id="$errors->has('activosSeleccionados.'.$indice.'.tipo') ? $fila.'-tipo-error' : null" />
                                @error("activosSeleccionados.$indice.tipo")
                                    <p id="{{ $fila }}-tipo-error" class="{{ $claseError }}">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="min-w-0">
                                <label for="{{ $fila }}-item" class="mb-1 block text-sm font-medium">
                                    Activo <span aria-hidden="true" class="text-red-700">*</span>
                                </label>
                                <x-searchable-select id="{{ $fila }}-item" wire:key="{{ $fila }}-item-{{ $tipo }}"
                                    label="Activo" model="activosSeleccionados.{{ $indice }}.item_id" :options="$opcionesActivo"
                                    :placeholder="$tipo === '' ? 'Selecciona primero el tipo' : 'Selecciona el activo'"
                                    :catalog="true" :required="true" :disabled="! isset($catalogos[$tipo])" :input-class="$claseSelector"
                                    :error-id="$errors->has('activosSeleccionados.'.$indice.'.item_id') ? $fila.'-item-error' : null" />
                                @error("activosSeleccionados.$indice.item_id")
                                    <p id="{{ $fila }}-item-error" class="{{ $claseError }}">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="min-w-0">
                                <label for="{{ $fila }}-cantidad" class="mb-1 block text-sm font-medium">
                                    Cantidad a prestar <span aria-hidden="true" class="text-red-700">*</span>
                                </label>
                                <input id="{{ $fila }}-cantidad" wire:key="{{ $fila }}-cantidad-{{ $tipo }}" type="number"
                                    @if ($esPorCantidad)
                                        wire:model.live.blur="activosSeleccionados.{{ $indice }}.cantidad" min="{{ $paso }}" step="{{ $paso }}" required
                                    @else
                                        value="1" readonly
                                    @endif
                                    @error("activosSeleccionados.$indice.cantidad") aria-invalid="true" @enderror
                                    @if ($descripcionCantidad !== '') aria-describedby="{{ $descripcionCantidad }}" @endif
                                    class="{{ $claseControl }} tabular-nums read-only:bg-field-disabled">
                                @if ($seleccion && ! $esPorCantidad)
                                    <p id="{{ $fila }}-cantidad-ayuda" class="mt-1 text-xs text-muted">Se presta una unidad por activo.</p>
                                @endif
                                @error("activosSeleccionados.$indice.cantidad")
                                    <p id="{{ $fila }}-cantidad-error" class="{{ $claseError }}">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="min-w-0">
                                <label for="{{ $fila }}-disponibilidad" class="mb-1 block text-sm font-medium">Disponibilidad actual</label>
                                <output id="{{ $fila }}-disponibilidad" for="{{ $fila }}-item"
                                    class="flex min-h-11 items-center gap-2 rounded-lg border border-line bg-canvas px-3 py-2 text-sm tabular-nums {{ $seleccion ? 'font-medium text-ink' : 'text-muted' }}">
                                    <x-icon name="inventory" class="size-4 text-muted" />
                                    @if ($disponibilidad !== null)
                                        {{ $disponibilidad }} {{ mb_strtolower($disponibilidad === '1' ? $unidadSingular : $unidadPlural) }}
                                    @else
                                        Selecciona un activo
                                    @endif
                                </output>
                            </div>
                        </div>
                    </div>
                @endforeach

                <dl aria-label="Resumen del préstamo" aria-live="polite" class="grid grid-cols-[auto_1fr] items-start gap-4 rounded-lg bg-accent-soft px-3 py-3 text-sm sm:px-4">
                    <div>
                        <dt class="text-xs text-muted">Activos en el préstamo</dt>
                        <dd class="mt-0.5 font-semibold tabular-nums">{{ count($activosSeleccionados) }}</dd>
                    </div>
                    <div class="min-w-0 text-right">
                        <dt class="text-xs text-muted">Cantidades a prestar</dt>
                        <dd class="mt-0.5 flex flex-wrap justify-end gap-x-3 font-semibold wrap-anywhere tabular-nums">
                            @forelse ($totalesPorUnidad as $nombre => $total)
                                @php($totalFormateado = $formatearCantidad($total['cantidad']))
                                <span wire:key="prestamo-total-{{ $nombre }}">{{ $totalFormateado }} {{ mb_strtolower($totalFormateado === '1' ? $total['singular'] : $nombre) }}</span>
                            @empty
                                0
                            @endforelse
                        </dd>
                    </div>
                </dl>
            </section>

            <div class="px-4 py-4 sm:px-6">
                <label for="prestamo-observaciones" class="mb-2 flex flex-wrap items-center gap-x-2 text-sm font-semibold">
                    <x-icon name="audit" class="size-4 text-muted" /> Observaciones <span class="text-xs font-normal text-muted">Opcional</span>
                </label>
                <textarea id="prestamo-observaciones" wire:model="observaciones" rows="2" maxlength="2000"
                    placeholder="Ej. Herramientas entregadas para trabajos de mantenimiento."
                    @error('observaciones') aria-invalid="true" aria-describedby="prestamo-observaciones-error" @enderror
                    class="{{ $claseControl }} block resize-y"></textarea>
                @error('observaciones')
                    <p id="prestamo-observaciones-error" class="{{ $claseError }}">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <footer class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-line bg-surface px-4 py-3 sm:px-6 sm:py-4">
            <p class="text-xs text-muted"><span aria-hidden="true" class="text-red-700">*</span> Campos obligatorios</p>
            <div class="ml-auto flex w-full flex-wrap gap-2 sm:w-auto">
                <button type="button" x-on:click="closeForm()" wire:loading.attr="disabled" wire:target="guardarPrestamo"
                    class="secondary-button grow disabled:opacity-60 sm:grow-0">Cancelar</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="guardarPrestamo, agregarActivo, eliminarActivo" class="primary-button grow sm:grow-0">
                    <x-icon name="save" class="size-4" />
                    <span wire:loading.remove wire:target="guardarPrestamo">Reservar artículos</span>
                    <span wire:loading wire:target="guardarPrestamo">Registrando…</span>
                </button>
            </div>
        </footer>
    </form>
</dialog>
