@php
    $catalogoTintas = $tintas->keyBy('id');
    $opcionesTintas = $catalogoTintas->map(fn ($tinta) => $tinta->nombre.' — '.$tinta->color.' — '.number_format($tinta->existencia_equivalente, 2).' bot.');
    $opcionesImpresoras = $equipos->mapWithKeys(fn ($equipo) => [
        $equipo->id => trim($equipo->marca?->nombre.' '.$equipo->modelo).' — Inv. '.$equipo->numero_inventario
            .($equipo->departamento ? ' — '.$equipo->departamento->nombre : ''),
    ]);
    $coloresSeleccionados = 0;
    $nivelesValidos = 0;
    $claseControl = 'min-h-11 w-full rounded-full border border-field-border bg-surface px-3 py-2 text-sm text-ink placeholder:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus aria-invalid:border-red-600';
    $claseSelector = $claseControl.' truncate pr-9 pl-4';
    $claseError = 'mt-1 text-sm text-red-700';
@endphp

<dialog wire:key="modal-nueva-recarga" wire:ignore.self x-data x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarRecarga.click()" aria-labelledby="recarga-titulo" aria-describedby="recarga-descripcion"
    class="m-auto max-h-none w-[calc(100%-1.5rem)] max-w-[44rem] overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-2xl backdrop:bg-overlay sm:w-[calc(100%-2rem)]">
    <form wire:submit="guardarRecarga" class="flex max-h-[calc(100dvh-1.5rem-2px)] flex-col sm:max-h-[calc(100dvh-2rem-2px)]">
        <header class="flex shrink-0 items-start gap-3 border-b border-line bg-surface px-4 py-4 text-ink sm:gap-4 sm:px-6 sm:py-5">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-canvas text-ink">
                <x-icon name="refill" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="recarga-titulo" class="text-lg leading-tight font-semibold sm:text-xl">Nueva recarga de tinta</h2>
                <p id="recarga-descripcion" class="mt-1 text-sm text-muted">Registra los colores recargados en una impresora.</p>
            </div>
            <button type="button" x-ref="cerrarRecarga" wire:click="cerrarModal" wire:loading.attr="disabled" wire:target="guardarRecarga"
                aria-label="Cerrar nueva recarga" class="icon-button rounded-full text-muted hover:bg-canvas hover:text-ink focus-visible:outline-focus disabled:opacity-60">
                <x-icon name="close" class="size-4" />
            </button>
        </header>

        <div class="min-h-0 divide-y divide-line overflow-y-auto overscroll-contain">
            <section aria-labelledby="recarga-impresora-titulo" class="space-y-3 px-4 py-4 sm:px-6">
                <h3 id="recarga-impresora-titulo" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="devices" class="size-4 text-muted" /> Datos de la impresora
                </h3>
                <div>
                    <label for="recarga-impresora" class="mb-1 block text-sm font-medium">
                        Impresora <span aria-hidden="true" class="text-red-700">*</span>
                    </label>
                    <x-searchable-select id="recarga-impresora" label="Impresora" model="equipoId"
                        :options="$opcionesImpresoras" placeholder="Selecciona la impresora"
                        :catalog="true" :required="true" :live="false" :autofocus="true"
                        :error-id="$errors->has('equipoId') ? 'recarga-impresora-error' : null" :input-class="$claseSelector" />
                    @error('equipoId')
                        <p id="recarga-impresora-error" class="{{ $claseError }}">{{ $message }}</p>
                    @enderror
                </div>
            </section>

            <section aria-labelledby="recarga-tintas-titulo" class="space-y-3 px-4 py-4 sm:px-6">
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                    <h3 id="recarga-tintas-titulo" class="text-base font-semibold">Tintas utilizadas</h3>
                    @if (auth()->user()->can('inventario.recargas.registrar'))
                        <button type="button" wire:click="agregarDetalle" wire:loading.attr="disabled" wire:target="agregarDetalle, eliminarDetalle, guardarRecarga"
                            class="secondary-button rounded-full border-accent/25 text-accent-ink hover:bg-accent-soft disabled:cursor-not-allowed disabled:opacity-60">
                            <x-icon name="plus" class="size-4" /> Agregar color
                        </button>
                    @endif
                </div>

                @error('detalles')
                    <p role="alert" class="{{ $claseError }}">{{ $message }}</p>
                @enderror

                @foreach ($detalles as $indice => $detalle)
                    @php
                        $fila = 'recarga-color-'.$indice;
                        $tintaId = $detalle['tinta_id'] ?? null;
                        $tintaSeleccionada = is_int($tintaId) || is_string($tintaId) ? $catalogoTintas->get($tintaId) : null;
                        $color = $tintaSeleccionada?->color;
                        $claseColor = match (mb_strtolower($color ?? '')) {
                            'negro' => 'bg-neutral-800',
                            'cian', 'cyan' => 'bg-cyan-600',
                            'magenta' => 'bg-pink-600',
                            'amarillo' => 'bg-yellow-500',
                            default => 'bg-accent',
                        };
                        $antes = $detalle['porcentaje_antes'] ?? null;
                        $agregado = $detalle['porcentaje_agregado'] ?? null;
                        $despues = is_numeric($antes) && is_numeric($agregado) ? (float) $antes + (float) $agregado : null;
                        $superaLimite = $despues !== null && $despues > 100;
                        $nivelValido = $despues !== null && $antes >= 0 && $agregado > 0 && ! $superaLimite;
                        $porcentaje = $despues === null ? '' : rtrim(rtrim(number_format($despues, 2, '.', ''), '0'), '.');
                        $coloresSeleccionados += (int) ($tintaSeleccionada !== null);
                        $nivelesValidos += (int) ($nivelValido && $tintaSeleccionada !== null);
                    @endphp

                    <div wire:key="{{ $fila }}" role="group" aria-labelledby="{{ $fila }}-titulo" class="overflow-hidden rounded-xl border border-line">
                        <div class="flex min-h-11 items-center justify-between gap-2 border-b border-line bg-canvas px-3 sm:px-4">
                            <h4 id="{{ $fila }}-titulo" class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5 py-2 text-sm font-semibold">
                                <x-icon name="drop" class="size-4 text-accent-ink" /> Color {{ $loop->iteration }}
                                @if ($color)
                                    <span class="inline-flex min-w-0 items-center gap-1.5 font-normal text-muted wrap-anywhere">
                                        <span class="size-2 shrink-0 rounded-full {{ $claseColor }}" aria-hidden="true"></span>{{ $color }}
                                    </span>
                                @endif
                            </h4>
                            @if (count($detalles) > 1)
                                @if (auth()->user()->can('inventario.recargas.registrar'))
                                    <button type="button" wire:click="eliminarDetalle({{ $indice }})" wire:loading.attr="disabled"
                                        wire:target="agregarDetalle, eliminarDetalle, guardarRecarga" aria-label="Quitar color {{ $loop->iteration }}"
                                        class="min-h-10 shrink-0 cursor-pointer rounded-lg px-2 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-60">Quitar</button>
                                @endif
                            @endif
                        </div>

                        <div class="grid grid-cols-2 gap-x-3 gap-y-3 p-3 sm:gap-x-4 sm:p-4">
                            <div class="col-span-2 min-w-0 sm:col-span-1">
                                <label for="{{ $fila }}-tinta" class="mb-1 block text-sm font-medium">
                                    Tinta <span aria-hidden="true" class="text-red-700">*</span>
                                </label>
                                <x-searchable-select id="{{ $fila }}-tinta" label="Tinta" model="detalles.{{ $indice }}.tinta_id"
                                    :options="$opcionesTintas" placeholder="Selecciona la tinta" :catalog="true" :required="true"
                                    :error-id="$errors->has('detalles.'.$indice.'.tinta_id') ? $fila.'-tinta-error' : null"
                                    :input-class="$claseSelector" />
                                @error("detalles.$indice.tinta_id")
                                    <p id="{{ $fila }}-tinta-error" class="{{ $claseError }}">{{ $message }}</p>
                                @enderror
                            </div>

                            @foreach (['porcentaje_antes' => ['Nivel antes (%)', '0'], 'porcentaje_agregado' => ['Agregado (%)', '0.01']] as $campo => [$etiqueta, $minimo])
                                <div wire:key="{{ $fila }}-{{ $campo }}" class="min-w-0">
                                    <label for="{{ $fila }}-{{ $campo }}" class="mb-1 block text-sm font-medium">
                                        {{ $etiqueta }} <span aria-hidden="true" class="text-red-700">*</span>
                                    </label>
                                    <input id="{{ $fila }}-{{ $campo }}" type="number" min="{{ $minimo }}" max="100" step="0.01"
                                        wire:model.live="detalles.{{ $indice }}.{{ $campo }}" required
                                        @error("detalles.$indice.$campo") aria-invalid="true" aria-describedby="{{ $fila }}-{{ $campo }}-error" @enderror
                                        class="{{ $claseControl }} tabular-nums">
                                    @error("detalles.$indice.$campo")
                                        <p id="{{ $fila }}-{{ $campo }}-error" class="{{ $claseError }}">{{ $message }}</p>
                                    @enderror
                                </div>
                            @endforeach

                            <div class="col-span-2 min-w-0 sm:col-span-1">
                                <label for="{{ $fila }}-nivel-final" class="mb-1 block text-sm font-medium">Nivel después</label>
                                <output id="{{ $fila }}-nivel-final" for="{{ $fila }}-porcentaje_antes {{ $fila }}-porcentaje_agregado"
                                    class="flex min-h-11 flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-full border px-3 py-2 text-sm font-semibold tabular-nums {{ $superaLimite ? 'border-red-200 bg-red-50 text-red-700' : 'border-line bg-canvas' }}">
                                    @if ($superaLimite)
                                        <span>{{ $porcentaje }} %</span>
                                        @if (! $errors->has("detalles.$indice.porcentaje_agregado"))
                                            <span class="text-xs font-medium">Máximo 100 %</span>
                                        @endif
                                    @elseif ($nivelValido)
                                        <span>{{ $porcentaje }} %</span>
                                        <span aria-hidden="true" class="h-1.5 min-w-16 flex-1 overflow-hidden rounded-full bg-line">
                                            <span class="block h-full rounded-full {{ $claseColor }}" style="width: {{ $porcentaje }}%"></span>
                                        </span>
                                    @else
                                        <span class="font-normal text-muted">Pendiente</span>
                                    @endif
                                </output>
                            </div>
                        </div>
                    </div>
                @endforeach

                <dl aria-label="Resumen de la recarga" aria-live="polite" class="flex flex-wrap justify-between gap-x-4 gap-y-2 rounded-lg bg-accent-soft px-3 py-3 text-sm sm:px-4">
                    <div>
                        <dt class="text-xs text-muted">Colores seleccionados</dt>
                        <dd class="mt-0.5 font-semibold tabular-nums">{{ $coloresSeleccionados }}</dd>
                    </div>
                    <div class="text-right">
                        <dt class="text-xs text-muted">Niveles válidos</dt>
                        <dd class="mt-0.5 font-semibold tabular-nums">{{ $nivelesValidos }} / {{ count($detalles) }}</dd>
                    </div>
                </dl>
            </section>

            <div class="px-4 py-4 sm:px-6">
                <label for="recarga-observaciones" class="mb-2 flex flex-wrap items-center gap-x-2 text-sm font-semibold">
                    <x-icon name="audit" class="size-4 text-muted" /> Observaciones <span class="text-xs font-normal text-muted">Opcional</span>
                </label>
                <textarea id="recarga-observaciones" wire:model="observaciones" rows="2" maxlength="2000"
                    placeholder="Información adicional sobre la recarga"
                    @error('observaciones') aria-invalid="true" aria-describedby="recarga-observaciones-error" @enderror
                    class="{{ $claseControl }} rounded-lg block resize-y"></textarea>
                @error('observaciones')
                    <p id="recarga-observaciones-error" class="{{ $claseError }}">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <footer class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-line bg-surface px-4 py-3 sm:px-6 sm:py-4">
            <p class="text-xs text-muted"><span aria-hidden="true" class="text-red-700">*</span> Campos obligatorios</p>
            <div class="ml-auto flex w-full flex-wrap gap-2 sm:w-auto">
                <button type="button" wire:click="cerrarModal" wire:loading.attr="disabled" wire:target="guardarRecarga"
                    class="secondary-button rounded-full grow disabled:opacity-60 sm:grow-0">Cancelar</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="guardarRecarga, agregarDetalle, eliminarDetalle"
                    class="primary-button rounded-full grow sm:grow-0">
                    <x-icon name="save" class="size-4" />
                    <span wire:loading.remove wire:target="guardarRecarga">Registrar recarga</span>
                    <span wire:loading wire:target="guardarRecarga">Registrando…</span>
                </button>
            </div>
        </footer>
    </form>
</dialog>
