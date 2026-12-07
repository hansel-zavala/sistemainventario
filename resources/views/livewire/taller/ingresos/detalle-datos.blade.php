@php
    $categoria = $ingreso->categoria_nombre ?? $ingreso->categoria?->nombre;
    $marca = trim((string) $ingreso->marca);
    $modelo = trim((string) $ingreso->modelo);
    $nombreEquipo = $modelo !== '' && mb_stripos($marca, $modelo) !== false ? $marca : trim($marca.' '.$modelo);
    $clasificacion = implode(' · ', array_filter([$categoria, $ingreso->tipo_equipo], static fn ($valor): bool => filled($valor)));
    $estadoFisico = match ($ingreso->estado_fisico) {
        'Excelente', 'Bueno' => ['check', 'text-emerald-800'],
        'Regular' => ['info', 'text-amber-800'],
        'Malo' => ['info', 'text-red-800'],
        default => ['info', 'text-muted'],
    };
    $horaIngreso = $ingreso->fecha_ingreso ? strtr($ingreso->fecha_ingreso->format('h:i a'), ['am' => 'a. m.', 'pm' => 'p. m.']) : null;
@endphp

<section aria-labelledby="equipo-recibido" class="rounded-xl border border-line p-3 sm:p-4">
    <div class="flex items-center gap-3">
        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-canvas text-muted">
            <x-icon name="devices" />
        </span>
        <div class="min-w-0">
            <h3 id="equipo-recibido" class="text-xs font-medium text-muted">Equipo recibido</h3>
            <p class="mt-0.5 text-base leading-tight font-semibold wrap-anywhere">{{ $nombreEquipo !== '' ? $nombreEquipo : ($ingreso->tipo_equipo ?? 'Equipo sin identificar') }}</p>
            @if ($clasificacion !== '')
                <p class="mt-1 text-xs wrap-anywhere text-muted">{{ $clasificacion }}</p>
            @endif
        </div>
    </div>

    <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 border-t border-line pt-3 sm:gap-x-5">
        @foreach (['Número de inventario' => $ingreso->numero_inventario, 'Número de serie' => $ingreso->numero_serie] as $etiqueta => $valor)
            <div wire:key="identificador-ingreso-{{ $loop->index }}" class="min-w-0">
                <dt class="text-xs text-muted">{{ $etiqueta }}</dt>
                <dd class="flex min-h-9 items-center gap-1 text-sm font-semibold">
                    <span class="min-w-0 wrap-anywhere">{{ filled($valor) ? $valor : 'Sin registrar' }}</span>
                    @if (filled($valor))
                        <button type="button" x-on:click="copiarIdentificador(@js((string) $valor), @js($etiqueta))"
                            aria-label="Copiar {{ mb_strtolower($etiqueta) }}" class="icon-button size-9 rounded-full">
                            <x-icon name="copy" class="size-3.5" />
                        </button>
                    @endif
                </dd>
            </div>
        @endforeach
        <div class="min-w-0">
            <dt class="text-xs text-muted">Condición</dt>
            <dd class="mt-1 text-sm font-semibold wrap-anywhere">{{ $ingreso->condicion_equipo ?? 'Sin registrar' }}</dd>
        </div>
        <div class="min-w-0">
            <dt class="text-xs text-muted">Estado físico</dt>
            <dd class="mt-1 flex items-center gap-1.5 text-sm font-semibold {{ $estadoFisico[1] }}">
                <x-icon :name="$estadoFisico[0]" class="size-3.5" /> {{ $ingreso->estado_fisico ?? 'Sin registrar' }}
            </dd>
        </div>
    </dl>
    <p role="status" x-text="estadoCopia" class="text-xs text-muted [&:not(:empty)]:mt-2"></p>
</section>

@if ($ingreso->firmado())
    <div class="flex gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-emerald-900">
        <x-icon name="check" class="mt-0.5 size-4" />
        <div>
            <p class="text-sm font-semibold">Hoja de ingreso firmada</p>
            <p class="mt-0.5 text-xs">Revisión {{ $ingreso->revision }} · {{ $ingreso->firmado_en->format('d/m/Y H:i') }}</p>
        </div>
    </div>
@else
    <div class="space-y-2">
        <div class="flex gap-2.5 rounded-xl border border-amber-200 bg-amber-50 p-3 text-amber-900">
            <x-icon name="edit" class="mt-0.5 size-4" />
            <div>
                <p class="text-sm font-semibold">Hoja de ingreso pendiente de firma</p>
                <p class="mt-0.5 text-xs">Revisión {{ $ingreso->revision }}</p>
            </div>
        </div>
        @include('livewire.taller.ingresos.firma')
    </div>
@endif

<section aria-labelledby="recepcion-ingreso" class="space-y-2">
    <h3 id="recepcion-ingreso" class="flex items-center gap-2 text-sm font-semibold">
        <x-icon name="audit" class="size-4 text-muted" /> Información de recepción
    </h3>
    <dl class="grid grid-cols-2 gap-x-3 gap-y-3 rounded-xl border border-line p-3 sm:gap-x-5 sm:p-4">
        @foreach ([
            ['Fecha de ingreso', $ingreso->fecha_ingreso?->format('d/m/Y'), 'calendar'],
            ['Hora de ingreso', $horaIngreso, 'clock'],
            ['Departamento de procedencia', $ingreso->departamento_nombre, 'building'],
            ['Entregado por', $ingreso->entregado_por, 'user'],
            ['Técnico que recibe', $ingreso->tecnico_nombre, 'tools'],
            ['Autoriza la revisión', $ingreso->autorizado_por, 'shield'],
        ] as [$etiqueta, $valor, $icono])
            <div wire:key="dato-recepcion-{{ $loop->index }}" class="min-w-0">
                <dt class="flex items-start gap-1 text-xs text-muted"><x-icon :name="$icono" class="mt-0.5 size-3" /> {{ $etiqueta }}</dt>
                <dd class="mt-1 text-sm font-medium wrap-anywhere">{{ filled($valor) ? $valor : 'Sin registrar' }}</dd>
            </div>
        @endforeach
    </dl>
</section>

<section aria-labelledby="caracteristicas-ingreso" class="space-y-2">
    <h3 id="caracteristicas-ingreso" class="flex items-center gap-2 text-sm font-semibold">
        <x-icon name="monitor" class="size-4 text-muted" /> Características del equipo
    </h3>
    <dl class="grid grid-cols-2 gap-x-3 gap-y-3 rounded-xl border border-line p-3 sm:gap-x-5 sm:p-4">
        @foreach ([
            'Categoría' => $categoria,
            'Tipo de equipo' => $ingreso->tipo_equipo,
            'Marca' => $ingreso->marca,
            'Modelo' => $ingreso->modelo,
            'Color' => $ingreso->color,
            'Condición' => $ingreso->condicion_equipo,
        ] as $etiqueta => $valor)
            <div wire:key="caracteristica-ingreso-{{ $loop->index }}" class="min-w-0">
                <dt class="text-xs text-muted">{{ $etiqueta }}</dt>
                <dd class="mt-1 text-sm font-medium wrap-anywhere">{{ filled($valor) ? $valor : 'Sin registrar' }}</dd>
            </div>
        @endforeach
    </dl>
</section>

<section aria-labelledby="motivo-ingreso" class="space-y-2">
    <h3 id="motivo-ingreso" class="flex items-center gap-2 text-sm font-semibold">
        <x-icon name="tools" class="size-4 text-muted" /> Motivo del ingreso
    </h3>
    <dl class="space-y-3 rounded-xl border border-line p-3 sm:p-4">
        <div>
            <dt class="flex items-center gap-1.5 text-xs font-semibold"><x-icon name="info" class="size-3.5 text-amber-800" /> Falla reportada o servicio solicitado</dt>
            <dd class="mt-1 text-sm whitespace-pre-wrap wrap-anywhere">{{ filled($ingreso->motivo) ? $ingreso->motivo : 'Sin registrar' }}</dd>
        </div>
        <div class="border-t border-line pt-3">
            <dt class="flex items-center gap-1.5 text-xs font-semibold"><x-icon name="audit" class="size-3.5 text-muted" /> Observaciones del equipo</dt>
            <dd class="mt-1 text-sm whitespace-pre-wrap wrap-anywhere text-muted">{{ filled($ingreso->observaciones) ? $ingreso->observaciones : 'Sin observaciones adicionales.' }}</dd>
        </div>
    </dl>
</section>

<section aria-labelledby="autorizaciones-ingreso" class="space-y-2">
    <h3 id="autorizaciones-ingreso" class="flex items-center gap-2 text-sm font-semibold">
        <x-icon name="shield" class="size-4 text-muted" /> Autorizaciones
    </h3>
    <div class="flex flex-wrap items-center gap-2.5 rounded-xl border border-line p-3 sm:px-4">
        <span @class(['grid size-9 shrink-0 place-items-center rounded-lg', $ingreso->autoriza_respaldo ? 'bg-emerald-100 text-emerald-800' : 'bg-canvas text-muted'])>
            <x-icon :name="$ingreso->autoriza_respaldo ? 'shield' : 'lock'" class="size-4" />
        </span>
        <div class="min-w-0 grow">
            <p class="text-sm font-semibold">Respaldo de información</p>
            <p class="mt-0.5 text-xs text-muted">{{ $ingreso->autoriza_respaldo ? 'Se cuenta con permiso para respaldar los datos del equipo.' : 'El ingreso no registra permiso para respaldar los datos del equipo.' }}</p>
        </div>
        <span @class(['ml-auto rounded-full px-2.5 py-1 text-xs font-semibold', $ingreso->autoriza_respaldo ? 'bg-emerald-100 text-emerald-800' : 'bg-canvas text-muted'])>
            {{ $ingreso->autoriza_respaldo ? 'Autorizado' : 'No autorizado' }}
        </span>
    </div>
</section>
