@php
    $idMovimiento = 'movimiento-'.$movimiento->fuente.'-'.$movimiento->origen_id;
    $fecha = \Illuminate\Support\Carbon::parse($movimiento->fecha);
    $tipo = \App\Services\Movimientos\HistorialMovimientosTable::TYPES[$movimiento->tipo] ?? $movimiento->tipo;
    $esTaller = \App\Services\Movimientos\HistorialMovimientosTable::esFuenteTaller($movimiento->fuente);
    $esEdicionTaller = $esTaller && str_starts_with($movimiento->tipo, 'edicion_');
    $referenciaTaller = $movimiento->fuente === \App\Services\Movimientos\HistorialMovimientosTable::FUENTE_INGRESOS
        ? 'Ingreso #'.$movimiento->referencia_id
        : $movimiento->articulo;
    $tituloDatosTaller = match ($movimiento->fuente) {
        \App\Services\Movimientos\HistorialMovimientosTable::FUENTE_SERVICIOS => 'Datos de la hoja',
        \App\Services\Movimientos\HistorialMovimientosTable::FUENTE_DIAGNOSTICOS => 'Datos del diagnóstico',
        \App\Services\Movimientos\HistorialMovimientosTable::FUENTE_PASES => 'Datos del pase de salida',
        default => 'Datos del ingreso',
    };
    $tipoArticulo = \App\Services\Movimientos\HistorialMovimientosTable::ITEMS[$movimiento->tipo_item] ?? 'Artículo';
    $iconoArticulo = match ($movimiento->tipo_item) {
        'equipo' => 'monitor',
        'herramienta' => 'tools',
        'tinta' => 'drop',
        default => 'box',
    };
    $numero = static fn (float $valor): string => number_format($valor, 2, '.', '');
    $conSigno = static fn (float $valor): string => ($valor > 0 ? '+' : '').$numero($valor);
    $cantidad = $movimiento->cantidad === null ? 'No registrada' : $numero((float) $movimiento->cantidad);
    $responsable = $movimiento->responsable ?? 'Usuario no disponible';
    $iniciales = collect(preg_split('/\s+/u', trim($responsable), -1, PREG_SPLIT_NO_EMPTY))
        ->take(2)->map(static fn (string $palabra): string => mb_strtoupper(mb_substr($palabra, 0, 1)))->implode('');
    $tieneBalance = $movimiento->anterior !== null && $movimiento->posterior !== null;
    $variacion = $tieneBalance ? round((float) $movimiento->posterior - (float) $movimiento->anterior, 2) : null;
    $colorVariacion = match (true) {
        $variacion > 0 => 'text-emerald-800',
        $variacion < 0 => 'text-red-800',
        default => 'text-muted',
    };
    $tieneNiveles = $movimiento->nivel_anterior !== null && $movimiento->nivel_posterior !== null;
    $incremento = $tieneNiveles ? round((float) $movimiento->nivel_posterior - (float) $movimiento->nivel_anterior, 2) : null;
    $colorNivel = match (mb_strtolower(trim($movimiento->color ?? ''))) {
        'negro' => 'bg-slate-700',
        'cian' => 'bg-cyan-600',
        'magenta' => 'bg-fuchsia-600',
        'amarillo' => 'bg-yellow-500',
        default => 'bg-indigo-600',
    };
    $informacionOperacion = match ($movimiento->tipo) {
        'salida' => [
            'Departamento de destino' => $movimiento->departamento,
            'Motivo' => $movimiento->motivo,
            'Persona que recibe' => $movimiento->receptor,
        ],
        'recarga' => [
            'Referencia' => 'Recarga #'.$movimiento->referencia_id,
            'Número de inventario de impresora' => $movimiento->numero_inventario ?? 'No registrado',
            'Color' => $movimiento->color,
        ],
        'prestamo' => [
            'Referencia' => 'Préstamo #'.$movimiento->referencia_id,
            'Departamento de destino' => $movimiento->departamento,
            'Persona que recibe' => $movimiento->receptor,
            'Devolución prevista' => $movimiento->fecha_prevista ? \Illuminate\Support\Carbon::parse($movimiento->fecha_prevista)->format('d/m/Y H:i') : null,
        ],
        'devolucion' => [
            'Referencia' => 'Préstamo #'.$movimiento->referencia_id,
            'Registro' => $movimiento->fuente === 'devoluciones_historicas' ? 'Devolución histórica' : null,
        ],
        default => [],
    };
    $informacionOperacion = array_filter($informacionOperacion, static fn ($valor): bool => filled($valor));
    $descripcion = filled($movimiento->observaciones) ? $movimiento->observaciones : 'Sin descripción registrada.';
    $textoCopia = $esTaller ? implode("\n", [
        $tipo,
        $referenciaTaller,
        $fecha->format('d/m/Y H:i'),
        $responsable,
        ...array_map(static fn (array $campo): string => $campo['etiqueta'].': '.($esEdicionTaller ? $campo['anterior'].' → ' : '').$campo['nuevo'], $movimiento->campos),
    ]) : implode("\n", [
        $indicador['titulo'],
        'Fecha: '.$fecha->format('d/m/Y H:i'),
        'Artículo: '.$movimiento->articulo.' ('.$tipoArticulo.')',
        'Cantidad: '.$cantidad.($movimiento->cantidad === null ? '' : ' '.$movimiento->unidad),
        'Usuario responsable: '.$responsable,
        ...($tieneBalance ? [
            'Existencia anterior: '.$numero((float) $movimiento->anterior).' '.$movimiento->unidad,
            'Existencia posterior: '.$numero((float) $movimiento->posterior).' '.$movimiento->unidad,
            'Variación de existencias: '.$conSigno($variacion).' '.$movimiento->unidad,
        ] : ['Sin balance de inventario registrado.']),
        ...($tieneNiveles ? [
            'Nivel de tinta anterior: '.$numero((float) $movimiento->nivel_anterior).'%',
            'Nivel de tinta posterior: '.$numero((float) $movimiento->nivel_posterior).'%',
            'Incremento del nivel de tinta: '.$conSigno($incremento).' puntos porcentuales',
        ] : []),
        ...array_map(static fn (string $etiqueta, string $valor): string => $etiqueta.': '.$valor, array_keys($informacionOperacion), array_values($informacionOperacion)),
        'Descripción: '.$descripcion,
    ]);
@endphp

<dialog wire:key="detalle-{{ $idMovimiento }}" wire:ignore.self data-trigger="{{ $idMovimiento }}"
    x-data="{
        estadoCopia: '',
        async cerrar() {
            const dialog = this.$root
            dialog.close()
            await this.$wire.cerrarDetalle()
            document.getElementById(dialog.dataset.trigger)?.focus({ preventScroll: true })
        },
        async copiar(texto) {
            try {
                await navigator.clipboard.writeText(texto)
                this.estadoCopia = 'Información copiada.'
            } catch {
                this.estadoCopia = 'No se pudo copiar la información.'
            }
        },
    }"
    x-init="$el.showModal()" x-on:cancel.prevent="cerrar()" aria-labelledby="detalle-movimiento-titulo" aria-describedby="detalle-movimiento-descripcion"
    class="m-auto max-h-none w-[calc(100%-1.5rem)] max-w-lg overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-2xl backdrop:bg-overlay sm:w-[calc(100%-2rem)]">
    <div class="flex max-h-[calc(100dvh-1.5rem-2px)] flex-col sm:max-h-[calc(100dvh-2rem-2px)]">
        <header class="shrink-0 border-b border-line px-4 py-3 sm:px-5">
            <div class="flex items-start gap-3">
                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-accent-soft text-accent-ink">
                    <x-icon name="movements" />
                </span>
                <div class="min-w-0 flex-1">
                    <h2 id="detalle-movimiento-titulo" class="text-lg leading-tight font-semibold">Detalle de movimiento</h2>
                    <p id="detalle-movimiento-descripcion" class="mt-1 text-xs text-muted">Consulta la información de la operación registrada.</p>
                </div>
                <button type="button" autofocus x-on:click="cerrar()" aria-label="Cerrar detalle de movimiento" class="icon-button rounded-full">
                    <x-icon name="close" class="size-4" />
                </button>
            </div>
            <p class="mt-1 flex items-center justify-end gap-1 text-xs text-muted"><x-icon name="lock" class="size-3" /> Solo lectura</p>
        </header>

        <div class="min-h-0 space-y-4 overflow-y-auto overscroll-contain px-4 py-4 sm:px-5">
            <section aria-labelledby="detalle-movimiento-tipo" class="rounded-xl border border-line p-3">
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl {{ $indicador['fondo'] }} {{ $indicador['texto'] }}">
                        <x-icon :name="$indicador['icono']" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-muted">Tipo de operación</p>
                        <h3 id="detalle-movimiento-tipo" class="mt-0.5 text-sm font-semibold wrap-anywhere">{{ $indicador['titulo'] }}</h3>
                    </div>
                    <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $indicador['fondo'] }} {{ $indicador['texto'] }}">{{ $tipo }}</span>
                </div>
                <time datetime="{{ $fecha->toIso8601String() }}" class="mt-3 flex flex-wrap justify-between gap-2 border-t border-line pt-3 text-xs font-medium tabular-nums">
                    <span class="flex items-center gap-1.5"><x-icon name="calendar" class="size-3.5 text-muted" /> {{ $fecha->format('d/m/Y') }}</span>
                    <span class="flex items-center gap-1.5"><x-icon name="clock" class="size-3.5 text-muted" /> {{ $fecha->format('H:i') }}</span>
                </time>
            </section>

            @if ($esTaller)
                <dl class="grid grid-cols-2 gap-3 rounded-xl border border-line p-3">
                    <div>
                        <dt class="text-xs text-muted">Referencia</dt>
                        <dd class="mt-0.5 text-sm font-medium">{{ $referenciaTaller }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">Usuario responsable</dt>
                        <dd class="mt-0.5 text-sm font-medium wrap-anywhere">{{ $responsable }}</dd>
                    </div>
                </dl>
                <section aria-labelledby="detalle-movimiento-campos" class="space-y-2">
                    <h3 id="detalle-movimiento-campos" class="text-sm font-semibold">{{ $esEdicionTaller ? 'Campos editados' : $tituloDatosTaller }}</h3>
                    <dl class="divide-y divide-line rounded-xl border border-line px-3">
                        @foreach ($movimiento->campos as $campo)
                            <div class="grid gap-1 py-2 sm:grid-cols-3 sm:gap-3">
                                <dt class="text-xs font-medium text-muted">{{ $campo['etiqueta'] }}</dt>
                                <dd @class(['text-sm whitespace-pre-wrap wrap-anywhere', 'sm:col-span-2' => ! $esEdicionTaller])>@if ($esEdicionTaller)<span class="block text-xs text-muted">Anterior</span>{{ $campo['anterior'] }}@else{{ $campo['nuevo'] }}@endif</dd>
                                @if ($esEdicionTaller)
                                    <dd class="text-sm whitespace-pre-wrap wrap-anywhere"><span class="block text-xs text-muted">Nuevo</span>{{ $campo['nuevo'] }}</dd>
                                @endif
                            </div>
                        @endforeach
                    </dl>
                </section>
            @else
            <section aria-labelledby="detalle-movimiento-articulo" class="space-y-2">
                <h3 id="detalle-movimiento-articulo" class="flex items-center gap-2 text-sm font-semibold"><x-icon name="box" class="size-4 text-muted" /> Información del artículo</h3>
                <div class="rounded-xl border border-line p-3">
                    <div class="flex items-center gap-2.5">
                        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-canvas text-muted"><x-icon :name="$iconoArticulo" class="size-4" /></span>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold wrap-anywhere">{{ $movimiento->articulo }}</p>
                            <p class="mt-0.5 text-xs text-muted">{{ $tipoArticulo }}</p>
                        </div>
                    </div>
                    <dl class="mt-3 grid grid-cols-2 gap-3 border-t border-line pt-3">
                        <div class="min-w-0">
                            <dt class="text-xs text-muted">Cantidad del movimiento</dt>
                            <dd class="text-lg font-semibold tabular-nums wrap-anywhere {{ $indicador['texto'] }}">{{ $cantidad }}</dd>
                            @if ($movimiento->cantidad !== null)
                                <dd class="text-xs text-muted">{{ $movimiento->unidad }}</dd>
                            @endif
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs text-muted">Tipo de artículo</dt>
                            <dd class="mt-0.5 text-sm font-medium wrap-anywhere">{{ $tipoArticulo }}</dd>
                        </div>
                    </dl>
                </div>
            </section>

            <section aria-labelledby="detalle-movimiento-responsable" class="space-y-2">
                <h3 id="detalle-movimiento-responsable" class="flex items-center gap-2 text-sm font-semibold"><x-icon name="user" class="size-4 text-muted" /> Usuario responsable</h3>
                <div class="flex items-center gap-2.5 rounded-xl border border-line p-3">
                    <span aria-hidden="true" class="grid size-9 shrink-0 place-items-center rounded-full bg-accent-soft text-xs font-semibold text-accent-ink">{{ $iniciales }}</span>
                    <div class="min-w-0">
                        <p class="text-sm font-semibold wrap-anywhere">{{ $responsable }}</p>
                        @if ($movimiento->responsable !== null)
                            <p class="mt-0.5 text-xs text-muted">Usuario que registró el movimiento</p>
                        @endif
                    </div>
                </div>
            </section>

            <section aria-labelledby="detalle-movimiento-balance" class="space-y-2">
                <h3 id="detalle-movimiento-balance" class="flex items-center gap-2 text-sm font-semibold"><x-icon name="inventory" class="size-4 text-muted" /> Balance de inventario</h3>
                @if ($tieneBalance)
                    <div class="rounded-xl border border-line p-3">
                        <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2 text-center">
                            <dl class="p-2">
                                <dt class="text-xs text-muted">Existencia anterior</dt>
                                <dd>
                                    <span class="mt-0.5 block text-lg font-semibold tabular-nums wrap-anywhere">{{ $numero((float) $movimiento->anterior) }}</span>
                                    <span class="block text-xs text-muted">{{ $movimiento->unidad }}</span>
                                </dd>
                            </dl>
                            <x-icon name="arrow-right" class="size-4 text-muted" />
                            <dl class="rounded-xl border border-line bg-canvas/55 p-2">
                                <dt class="text-xs text-muted">Existencia posterior</dt>
                                <dd>
                                    <span class="mt-0.5 block text-lg font-semibold tabular-nums wrap-anywhere {{ $colorVariacion }}">{{ $numero((float) $movimiento->posterior) }}</span>
                                    <span class="block text-xs text-muted">{{ $movimiento->unidad }}</span>
                                </dd>
                            </dl>
                        </div>
                        <dl class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3 text-xs">
                            <dt class="flex items-center gap-1.5 font-medium">
                                <x-icon :name="$variacion < 0 ? 'arrow-down' : ($variacion > 0 ? 'arrow-up' : 'movements')" class="size-3.5 {{ $colorVariacion }}" /> Variación de existencias
                            </dt>
                            <dd class="text-sm font-semibold tabular-nums {{ $colorVariacion }}">{{ $conSigno($variacion) }} {{ $movimiento->unidad }}</dd>
                        </dl>
                    </div>
                @else
                    <div class="flex gap-2 rounded-xl bg-canvas/55 p-3">
                        <x-icon name="info" class="mt-0.5 size-4 text-muted" />
                        <div>
                            <p class="text-sm font-medium">Sin balance de inventario registrado</p>
                            <p class="mt-0.5 text-xs text-muted">El historial no conserva las existencias anterior y posterior de esta operación.</p>
                        </div>
                    </div>
                @endif
            </section>

            @if ($tieneNiveles)
                <section aria-labelledby="detalle-movimiento-niveles" class="space-y-2">
                    <h3 id="detalle-movimiento-niveles" class="flex items-center gap-2 text-sm font-semibold"><x-icon name="printer" class="size-4 text-muted" /> Nivel de tinta de la impresora</h3>
                    <div class="space-y-3 rounded-xl border border-line p-3">
                        @foreach (['Nivel anterior' => $movimiento->nivel_anterior, 'Nivel posterior' => $movimiento->nivel_posterior] as $etiqueta => $nivel)
                            @php($porcentaje = min(100, max(0, (float) $nivel)))
                            <div wire:key="nivel-movimiento-{{ $loop->index }}" class="space-y-1.5">
                                <p class="flex items-center justify-between gap-2 text-xs">
                                    <span class="text-muted">{{ $etiqueta }}</span>
                                    <span class="font-semibold tabular-nums">{{ $numero((float) $nivel) }}%</span>
                                </p>
                                <div role="meter" aria-label="{{ $etiqueta }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $porcentaje }}" aria-valuetext="{{ $numero((float) $nivel) }}%"
                                    class="h-2 overflow-hidden rounded-full bg-canvas">
                                    <div class="h-full rounded-full {{ $colorNivel }}" style="width: {{ $porcentaje }}%"></div>
                                </div>
                            </div>
                        @endforeach
                        <dl class="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3 text-xs">
                            <dt class="text-muted">Incremento del nivel de tinta</dt>
                            <dd class="text-sm font-semibold tabular-nums text-emerald-800">{{ $conSigno($incremento) }} puntos porcentuales</dd>
                        </dl>
                    </div>
                </section>
            @endif

            @if ($informacionOperacion !== [])
                <details open class="group space-y-2">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-2 rounded text-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus [&::-webkit-details-marker]:hidden">
                        <span class="flex items-center gap-2"><x-icon name="audit" class="size-4 text-muted" /> Información de la operación</span>
                        <x-icon name="chevron" class="size-3.5 rotate-90 text-muted group-open:-rotate-90" />
                    </summary>
                    <dl class="grid grid-cols-2 gap-3 rounded-xl border border-line p-3">
                        @foreach ($informacionOperacion as $etiqueta => $valor)
                            <div wire:key="dato-movimiento-{{ $loop->index }}" class="min-w-0">
                                <dt class="text-xs text-muted wrap-anywhere">{{ $etiqueta }}</dt>
                                <dd class="mt-0.5 text-sm font-medium wrap-anywhere">{{ $valor }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </details>
            @endif

            <section aria-labelledby="detalle-movimiento-notas" class="space-y-2">
                <h3 id="detalle-movimiento-notas" class="flex items-center gap-2 text-sm font-semibold"><x-icon name="audit" class="size-4 text-muted" /> Descripción del movimiento</h3>
                <p class="px-1 text-sm whitespace-pre-wrap wrap-anywhere text-muted">{{ $descripcion }}</p>
            </section>

            <div class="flex gap-2 border-t border-line pt-3">
                <x-icon name="shield" class="mt-0.5 size-4 text-muted" />
                <div>
                    <p class="text-xs font-semibold">Registro histórico de inventario</p>
                    <p class="mt-0.5 text-xs text-muted">Las cantidades corresponden al momento en que se registró la operación.</p>
                </div>
            </div>
            @endif
        </div>

        <footer class="flex shrink-0 flex-wrap items-center gap-2 border-t border-line bg-surface px-4 py-3 sm:px-5">
            <button type="button" x-on:click="copiar(@js($textoCopia))" class="secondary-button rounded-full">
                <x-icon name="copy" class="size-4" /> Copiar información
            </button>
            <p x-show="estadoCopia" x-cloak role="status" x-text="estadoCopia" class="w-full text-xs text-muted"></p>
        </footer>
    </div>
</dialog>
