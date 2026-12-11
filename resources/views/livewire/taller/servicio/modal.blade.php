@php
    $equipoSoloLectura = $equipoVinculado !== [];
    $marcaVinculada = $equipoVinculado['marca'] ?? '';
    $modeloVinculado = $equipoVinculado['modelo'] ?? '';
    $equipoNombre = $modeloVinculado !== '' && mb_stripos($marcaVinculada, $modeloVinculado) !== false
        ? $marcaVinculada
        : trim($marcaVinculada.' '.$modeloVinculado);
    $fuenteEquipo = $ingreso ? 'del ingreso relacionado' : 'del inventario tecnológico';
@endphp

<dialog wire:key="modal-servicio-{{ $token }}" wire:ignore.self x-data x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarServicio.click()" aria-labelledby="titulo-servicio"
    class="m-auto max-h-none w-[calc(100%-1.5rem)] max-w-3xl overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-xl backdrop:bg-overlay sm:w-[calc(100%-2rem)]">
    <form wire:submit="guardar" novalidate class="flex max-h-[calc(100dvh-1.5rem-2px)] flex-col sm:max-h-[calc(100dvh-2rem-2px)]">
        <header class="flex shrink-0 items-center gap-3 border-b border-line px-4 py-3 sm:px-5">
            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-accent-soft text-accent-ink"><x-icon name="audit" /></span>
            <div class="min-w-0 grow">
                <h2 id="titulo-servicio" class="text-lg font-semibold">{{ $servicioEditando ? 'Editar hoja '.$servicioEditando->folio() : 'Nueva hoja de servicio' }}</h2>
                @unless ($servicioEditando)
                    <p class="text-xs text-muted">Registra la atención técnica y los trabajos realizados al equipo.</p>
                @endunless
            </div>
            <button type="button" x-ref="cerrarServicio" wire:click="cerrarHoja" wire:loading.attr="disabled" wire:target="guardar"
                aria-label="Cerrar hoja de servicio" class="icon-button rounded-full"><x-icon name="close" class="size-4" /></button>
        </header>

        <div class="min-h-0 space-y-5 overflow-y-auto overscroll-contain p-4 sm:px-5">
            @error('servicio')
                <p role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ $message }}</p>
            @enderror
            @if (! $servicioEditando || $equipoSoloLectura)
            <section aria-labelledby="origen-servicio" class="rounded-xl border border-line bg-canvas/60 p-3 sm:p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 id="origen-servicio" class="flex items-center gap-2 text-sm font-semibold">
                        <x-icon name="audit" class="size-4 text-accent-ink" /> Ingreso o equipo relacionado
                        @unless ($servicioEditando)<span class="text-xs font-normal text-muted">Opcional</span>@endunless
                    </h3>
                    @if ($equipoSoloLectura)<span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800">Vinculado</span>@endif
                </div>
                @if ($equipoSoloLectura)
                    <div class="mt-3 flex items-center gap-3 rounded-lg bg-surface p-3">
                        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-accent-soft text-accent-ink">
                            <x-icon :name="$ingreso ? 'audit' : 'monitor'" class="size-4" />
                        </span>
                        <div class="min-w-0 text-sm wrap-anywhere">
                            <p class="font-semibold">{{ $ingreso ? 'Ingreso '.$ingreso->folio : 'Equipo de inventario' }}</p>
                            <p>{{ $equipoNombre ?: $equipoVinculado['tipo_aparato'] }}</p>
                            <p class="text-xs text-muted">
                                {{ $ingreso ? $ingreso->departamento_nombre : $equipoInventario['departamento'] }}
                                @if (filled($equipoVinculado['numero_inventario'])) · Inventario {{ $equipoVinculado['numero_inventario'] }}@endif
                            </p>
                        </div>
                    </div>
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3">
                        <p class="flex items-center gap-1.5 text-xs text-muted"><x-icon name="lock" class="size-3.5" /> Datos precargados {{ $fuenteEquipo }}. La información del equipo está protegida.</p>
                        @unless ($servicioEditando)
                            <button type="button" wire:click="{{ $ingreso ? 'quitarIngreso' : 'quitarEquipoInventario' }}" wire:loading.attr="disabled" class="secondary-button rounded-full">Quitar vínculo</button>
                        @endunless
                    </div>
                @else
                    <label for="servicio-buscar-referencia" class="mt-2 block text-xs text-muted">Busca por folio de ingreso o número de inventario.</label>
                    <input id="servicio-buscar-referencia" type="search" wire:model.live.debounce.300ms="buscarReferencia" maxlength="100"
                        x-on:keydown.enter.prevent class="profile-input mt-1 max-w-sm rounded-full" placeholder="Ej. T-0003 o 411010">
                    @if ($ingresosEncontrados->isNotEmpty() || $equiposEncontrados->isNotEmpty())
                        <ul class="mt-2 space-y-1">
                            @foreach ($ingresosEncontrados as $resultado)
                                <li wire:key="resultado-servicio-ingreso-{{ $resultado->id }}">
                                    <button type="button" wire:click="seleccionarIngreso({{ $resultado->id }})" wire:loading.attr="disabled"
                                        class="w-full cursor-pointer rounded-lg border border-line bg-surface px-3 py-2 text-left text-sm wrap-anywhere hover:bg-accent-soft">
                                        <span class="font-semibold text-accent-ink">Ingreso {{ $resultado->folio }}</span> · {{ $resultado->tipo_equipo }} · {{ $resultado->departamento_nombre }}
                                    </button>
                                </li>
                            @endforeach
                            @foreach ($equiposEncontrados as $equipoEncontrado)
                                <li wire:key="resultado-servicio-equipo-{{ $equipoEncontrado->id }}">
                                    <button type="button" wire:click="seleccionarEquipoInventario({{ $equipoEncontrado->id }})" wire:loading.attr="disabled"
                                        class="w-full cursor-pointer rounded-lg border border-line bg-surface px-3 py-2 text-left text-sm wrap-anywhere hover:bg-accent-soft">
                                        <span class="font-semibold text-accent-ink">Inventario {{ $equipoEncontrado->numero_inventario }}</span>
                                        · {{ $equipoEncontrado->tipoEquipo->nombre }} · {{ $equipoEncontrado->marca->nombre }} {{ $equipoEncontrado->modelo }}
                                        · {{ $equipoEncontrado->departamento->nombre }}
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @elseif (filled($buscarReferencia))
                        <p role="status" class="mt-2 text-sm text-muted">No se encontraron ingresos ni equipos. Puedes capturar los datos del equipo en el formulario.</p>
                    @endif
                @endif
            </section>
            @endif

            @foreach ([
                'entrega' => ['Información de entrega', 'Datos del departamento y usuario solicitante.', 'audit', ['departamento' => ['Departamento', 'select', null, true], 'usuario' => ['Nombre del usuario', 'text', 255, true], 'entrega_en' => ['Fecha y hora de entrega', 'datetime-local', null, true]]],
                'equipo' => ['Información del equipo', 'Características e identificación del aparato.', 'monitor', ['tipo_aparato' => ['Tipo de aparato', 'select', null, false], 'marca' => ['Marca', 'select', null, false], 'modelo' => ['Modelo', 'text', 100, false], 'numero_inventario' => ['Número de inventario', 'text', 100, false], 'numero_serie' => ['Número de serie', 'text', 100, false], 'descripcion_equipo' => ['Descripción del equipo', 'textarea', 2000, false]]],
                'atencion' => ['Atención técnica', 'Documenta el diagnóstico y los trabajos efectuados.', 'tools', ['falla_reportada' => ['Falla reportada por el usuario', 'textarea', 3000, false], 'accesorios' => ['Accesorios o periféricos entregados', 'textarea', 2000, false], 'trabajo_realizado' => ['Trabajo realizado por Informática', 'textarea', 3000, true], 'tecnico_asignado' => ['Técnico asignado', 'select', null, true]]],
                'recepcion' => ['Información de recepción', 'Datos de la persona que recibe el equipo.', 'box-in', ['recibido_por' => ['Recibido por', 'text', 255, false], 'recepcion_en' => ['Fecha y hora de recepción', 'datetime-local', null, false]]],
            ] as $seccion => [$titulo, $descripcion, $icono, $campos])
                @php($soloLectura = $seccion === 'equipo' && $equipoSoloLectura)
                <section wire:key="seccion-servicio-{{ $seccion }}-{{ $soloLectura ? 'vinculada' : 'editable' }}" aria-labelledby="titulo-servicio-{{ $seccion }}" class="space-y-2">
                    <div class="flex items-center gap-2.5">
                        <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-accent-soft text-accent-ink"><x-icon :name="$icono" class="size-4" /></span>
                        <div class="min-w-0 grow">
                            <h3 id="titulo-servicio-{{ $seccion }}" class="text-sm font-semibold">{{ $titulo }}</h3>
                            <p class="text-xs text-muted">{{ $descripcion }}</p>
                        </div>
                        @if ($soloLectura)
                            <span class="inline-flex shrink-0 items-center gap-1 rounded-full border border-line bg-canvas px-2 py-1 text-xs text-muted"><x-icon name="lock" class="size-3" /> Solo lectura</span>
                        @endif
                    </div>
                    <div class="rounded-xl border border-line p-3 sm:p-4">
                    @if ($soloLectura)
                        <div class="mb-3 border-b border-line pb-3">
                            <p class="text-sm font-semibold wrap-anywhere">{{ $equipoNombre ?: ($equipoVinculado['tipo_aparato'] ?: 'Equipo vinculado') }}</p>
                            <p id="servicio-equipo-protegido" class="mt-1 flex items-center gap-1.5 text-xs text-muted"><x-icon name="info" class="size-3.5" /> Estos datos provienen {{ $fuenteEquipo }}.</p>
                        </div>
                    @endif
                    <div class="mt-1 grid gap-x-4 gap-y-3 sm:grid-cols-2">
                        @foreach ($campos as $campo => [$etiqueta, $tipo, $maximo, $obligatorio])
                            @php($propiedad = $campo === 'tecnico_asignado' ? 'tecnicoId' : 'datos.'.$campo)
                            <div wire:key="campo-servicio-{{ $campo }}" @class(['min-w-0', 'sm:col-span-2' => $tipo === 'textarea'])>
                                <label for="servicio-{{ $campo }}" class="block text-sm font-medium">{{ $etiqueta }} @if ($obligatorio)<span aria-hidden="true" class="text-red-700">*</span>@endif</label>
                                @if ($soloLectura)
                                    <div class="relative mt-1">
                                        <x-icon name="lock" class="pointer-events-none absolute top-3.5 right-3 size-3.5 text-muted" />
                                        @if ($tipo === 'textarea')
                                            <textarea id="servicio-{{ $campo }}" readonly rows="2" aria-describedby="servicio-equipo-protegido"
                                                class="profile-input cursor-default border-line bg-canvas pr-9 text-ink">{{ filled($equipoVinculado[$campo]) ? $equipoVinculado[$campo] : 'No registrado' }}</textarea>
                                        @else
                                            <input id="servicio-{{ $campo }}" type="text" readonly aria-describedby="servicio-equipo-protegido"
                                                value="{{ filled($equipoVinculado[$campo]) ? $equipoVinculado[$campo] : 'No registrado' }}"
                                                class="profile-input cursor-default rounded-full border-line bg-canvas pr-9 text-ink">
                                        @endif
                                    </div>
                                @elseif ($tipo === 'select')
                                    @php($seleccionado = $campo === 'tecnico_asignado' ? $tecnicoId : ($datos[$campo] ?? ''))
                                    <div class="mt-1 flex items-center gap-2">
                                        <x-catalogo-select id="servicio-{{ $campo }}" wire:model="{{ $propiedad }}" :required="$obligatorio"
                                            aria-describedby="error-servicio-{{ $campo }}" :aria-invalid="$errors->has($propiedad) ? 'true' : null" class="min-h-12">
                                            <option value="">Selecciona {{ mb_strtolower($etiqueta) }}</option>
                                            @foreach ($opcionesFormulario[$campo] as $valor => $nombre)
                                                <option value="{{ $valor }}" @selected((string) $valor === $seleccionado)>{{ $nombre }}</option>
                                            @endforeach
                                        </x-catalogo-select>
                                        @if (isset($catalogosRapidos[$campo]))
                                            <x-catalogo-rapido-boton :tipo="$catalogosRapidos[$campo]" :titulo="'Agregar '.mb_strtolower($etiqueta)" />
                                        @endif
                                    </div>
                                @elseif ($tipo === 'textarea')
                                    <textarea id="servicio-{{ $campo }}" wire:model="datos.{{ $campo }}" rows="2" maxlength="{{ $maximo }}"
                                        @required($obligatorio) aria-describedby="error-servicio-{{ $campo }}"
                                        @if ($errors->has('datos.'.$campo)) aria-invalid="true" @endif class="profile-input mt-1"></textarea>
                                @else
                                    <input id="servicio-{{ $campo }}" type="{{ $tipo }}"
                                        @if (in_array($campo, $identificadoresEquipo, true)) wire:model.live.blur="{{ $propiedad }}" @else wire:model="{{ $propiedad }}" @endif
                                        @if ($maximo) maxlength="{{ $maximo }}" @endif @required($obligatorio)
                                        aria-describedby="error-servicio-{{ $campo }}" @if ($errors->has($propiedad)) aria-invalid="true" @endif class="profile-input mt-1 rounded-full aria-invalid:border-red-600">
                                @endif
                                <p id="error-servicio-{{ $campo }}" aria-live="polite" class="text-sm text-red-700">@error($propiedad) {{ $message }} @enderror</p>
                            </div>
                        @endforeach
                    </div>
                    @if ($loop->last)
                        <p class="mt-3 text-xs text-muted">Las copias incluyen espacio para la firma del técnico, la firma y sello de quien recibe y la firma de la jefatura de Informática.</p>
                    @endif
                    </div>
                </section>
            @endforeach
        </div>

        <footer class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t border-line bg-surface px-4 py-3 sm:px-5">
            <p class="text-xs text-muted"><span aria-hidden="true" class="text-red-700">*</span> Campos obligatorios</p>
            <div class="ml-auto flex flex-wrap justify-end gap-2">
                <button type="button" wire:click="cerrarHoja" wire:loading.attr="disabled" wire:target="guardar" class="secondary-button rounded-full">Cancelar</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="guardar, seleccionarIngreso, quitarIngreso, seleccionarEquipoInventario, quitarEquipoInventario" class="primary-button rounded-full">
                    <x-icon name="save" class="size-4" /> {{ $servicioEditando ? 'Guardar cambios' : 'Guardar hoja de servicio' }}
                </button>
            </div>
        </footer>
    </form>
</dialog>

@if ($tipoCatalogo !== '')
    <x-catalogo-rapido-equipo id="catalogo-servicio" :tipo="$tipoCatalogo" :categoria="null" :opciones="[]"
        :vinculable="false" :vincular-existente="false" input-class="rounded-full" />
@endif
