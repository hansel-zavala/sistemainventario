<section aria-labelledby="recepcion-ingreso" class="rounded-xl border border-line bg-surface p-4 sm:p-6">
    <div class="flex items-start gap-3">
        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-accent-soft text-accent"><x-icon name="audit" class="size-4" /></span>
        <div>
            <h2 id="recepcion-ingreso" class="font-semibold text-ink">1. Datos de recepción</h2>
            <p class="text-sm text-muted">Información de la entrega del equipo</p>
        </div>
    </div>
    <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <div>
            <label for="fecha-ingreso" class="block text-sm font-medium text-ink">Fecha y hora de ingreso <span aria-hidden="true" class="text-red-700">*</span></label>
            <input id="fecha-ingreso" type="datetime-local" wire:model="datos.fecha_ingreso" required aria-describedby="error-fecha-ingreso" @if ($errors->has('datos.fecha_ingreso')) aria-invalid="true" @endif class="profile-input rounded-full mt-1">
            <p id="error-fecha-ingreso" class="mt-1 text-sm text-red-700">@error('datos.fecha_ingreso') {{ $message }} @enderror</p>
        </div>
        <div>
            <label for="departamento-ingreso" class="block text-sm font-medium text-ink">Departamento de procedencia <span aria-hidden="true" class="text-red-700">*</span></label>
            <div class="mt-1 flex items-center gap-2">
                <select id="departamento-ingreso" wire:model="datos.departamento_id" required aria-describedby="error-departamento-ingreso" @if ($errors->has('datos.departamento_id')) aria-invalid="true" @endif class="profile-input rounded-full min-w-0">
                    <option value="">Selecciona un departamento</option>
                    @foreach ($departamentos as $departamento)
                        <option wire:key="departamento-{{ $departamento->id }}" value="{{ $departamento->id }}">{{ $departamento->nombre }}</option>
                    @endforeach
                </select>
                <x-catalogo-rapido-boton tipo="departamento" titulo="Nuevo departamento" />
            </div>
            <p id="error-departamento-ingreso" class="mt-1 text-sm text-red-700">@error('datos.departamento_id') {{ $message }} @enderror</p>
        </div>
        <div>
            <label for="entrega-ingreso" class="block text-sm font-medium text-ink">Nombre de quien entrega <span aria-hidden="true" class="text-red-700">*</span></label>
            <input id="entrega-ingreso" type="text" wire:model.blur="datos.entregado_por" maxlength="255" placeholder="Nombre completo" required aria-describedby="error-entrega-ingreso" @if ($errors->has('datos.entregado_por')) aria-invalid="true" @endif class="profile-input rounded-full mt-1">
            <p id="error-entrega-ingreso" class="mt-1 text-sm text-red-700">@error('datos.entregado_por') {{ $message }} @enderror</p>
        </div>
        <div>
            <label for="tecnico-ingreso" class="block text-sm font-medium text-ink">Técnico que recibe</label>
            <div class="relative mt-1">
                <x-icon name="user" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted" />
                <input id="tecnico-ingreso" value="{{ $tecnicoNombre }}" readonly class="profile-input rounded-full bg-canvas pl-9">
            </div>
        </div>
    </div>
</section>

<section aria-labelledby="equipo-ingreso" class="rounded-xl border border-line bg-surface p-4 sm:p-6">
    <div class="flex items-start gap-3">
        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-accent-soft text-accent"><x-icon name="monitor" class="size-4" /></span>
        <div>
            <h2 id="equipo-ingreso" class="font-semibold text-ink">2. Identificación del equipo</h2>
            @if ($equipoId === null && $equipoTallerId === null)
                <p class="text-sm text-muted">Selecciona cómo deseas identificar el equipo</p>
            @endif
        </div>
    </div>

    @if ($equipoId === null && $equipoTallerId === null)
        <fieldset class="mt-4 grid gap-2 sm:grid-cols-2">
            <legend class="sr-only">Método de identificación</legend>
            @foreach (['buscar' => 'Buscar equipo del inventario', 'registrar' => 'Registrar un equipo nuevo'] as $modo => $etiqueta)
                <label wire:key="modo-identificacion-{{ $modo }}" class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border border-line px-3 py-2 text-sm font-medium text-ink has-checked:border-accent has-checked:bg-accent-soft">
                    <input type="radio" name="modo_identificacion" value="{{ $modo }}" wire:model.live="modoIdentificacion" @checked($modoIdentificacion === $modo) class="size-4 shrink-0 accent-accent">
                    {{ $etiqueta }}
                </label>
            @endforeach
        </fieldset>
    @else
        <div class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-accent-soft px-3 py-2 text-sm text-ink">
            <p class="flex items-center gap-2 font-medium">
                <x-icon name="check" class="size-4 text-accent" />
                {{ $equipoId !== null ? 'Equipo seleccionado de Inventario' : 'Equipo registrado en Taller' }}
            </p>
            <button type="button" wire:click="capturarOtroEquipo" wire:loading.attr="disabled" class="secondary-button">Elegir otro equipo</button>
        </div>
    @endif

    @if ($busquedaPendiente)
        <div wire:key="busqueda-equipo-ingreso" class="mt-4 rounded-lg border border-line bg-canvas p-3 sm:p-4">
            <label for="buscar-equipo-ingreso" class="block text-sm font-medium text-ink">Buscar por número de inventario</label>
            <div class="relative mt-1">
                <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted" />
                <input id="buscar-equipo-ingreso" type="search" wire:model.live.debounce.300ms="buscarEquipo" maxlength="100"
                    placeholder="Escribe el número de inventario" aria-describedby="ayuda-buscar-equipo error-buscar-equipo"
                    @if ($errors->has('buscarEquipo')) aria-invalid="true" @endif class="profile-input rounded-full pl-9">
            </div>
            <p id="ayuda-buscar-equipo" class="mt-2 text-sm text-muted">Al seleccionar un equipo, se completarán sus datos automáticamente.</p>
            <p id="error-buscar-equipo" class="mt-1 text-sm text-red-700">@error('buscarEquipo') <span role="alert">{{ $message }}</span> @enderror</p>
            <p wire:loading.delay wire:target="buscarEquipo" role="status" class="mt-2 text-sm text-muted">Buscando equipos…</p>
            @include('livewire.taller.ingresos.resultados-equipo', ['resultados' => $resultadosEquipo, 'consulta' => $buscarEquipo, 'accion' => 'seleccionarEquipo'])
        </div>
    @else
        <div wire:key="datos-equipo-ingreso">
            @if ($equipoId === null && ! $corrigiendo)
                <fieldset class="mt-4 rounded-lg border border-line px-3 pb-3 sm:px-4">
                    <legend class="px-1 text-sm font-medium text-ink">¿Dónde se registrará el equipo?</legend>
                    <div class="grid gap-1 pt-1">
                        @foreach ([
                            1 => ['Inventario y Taller', 'Se agregará al inventario al emitir la hoja de ingreso.'],
                            0 => ['Solo Taller', 'Se registrará únicamente para su atención técnica.'],
                        ] as $destino => [$etiqueta, $descripcion])
                            <label wire:key="destino-ingreso-{{ $destino }}" class="flex min-h-10 cursor-pointer items-center gap-3 rounded-md px-2 py-1 text-sm text-ink hover:bg-canvas">
                                <input type="radio" name="alta_inventario" value="{{ $destino }}" wire:model.live="datos.alta_inventario" @checked($altaEnIngreso === (bool) $destino) class="size-4 shrink-0 accent-accent">
                                <span class="flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
                                    <span class="font-medium">{{ $etiqueta }}</span>
                                    <span class="text-xs text-muted">{{ $descripcion }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endif

            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                @foreach ([
                    'categoria' => null,
                    'tipo_equipo' => ['Tipo de equipo', 100, ''],
                    'marca' => ['Marca', 100, ''],
                    'modelo' => ['Modelo', 100, 'Ej. Latitude 5420'],
                    'numero_inventario' => ['Número de inventario', 100, 'Código de inventario'],
                    'numero_serie' => null,
                    'color' => ['Color', 50, 'Ej. Negro'],
                ] as $campo => $definicion)
                    @if ($definicion === null)
                        @include('livewire.taller.ingresos.campos-alta', [
                            'grupo' => 'datos', 'campoAlta' => $campo, 'soloLectura' => $equipoId !== null,
                            'serieRequerida' => $altaEnIngreso, 'categoriaRequerida' => ! $corrigiendo || filled($datos['categoria_alta_id'] ?? null),
                        ])
                        @continue
                    @endif
                    @php([$etiqueta, $longitud, $ejemplo] = $definicion)
                    <div wire:key="identificacion-{{ $campo }}-{{ $equipoId ?? 'manual' }}">
                        <label for="ingreso-{{ $campo }}" class="block text-sm font-medium text-ink">
                            {{ $etiqueta }}
                            @if ($equipoId === null && ($altaEnIngreso || $campo === 'tipo_equipo' || ($campo === 'marca' && ! $corrigiendo)))
                                <span aria-hidden="true" class="text-red-700">*</span>
                            @endif
                        </label>
                        @if ($equipoId !== null)
                            <input id="ingreso-{{ $campo }}" type="text" value="{{ $datos[$campo] ?? 'Sin registrar' }}" readonly class="profile-input rounded-full mt-1 bg-canvas">
                        @elseif (isset($opcionesCatalogo[$campo]))
                            @php($nombreGuardado = $catalogoGuardado[$campo] ?? null)
                            @php($sinCategoria = blank($datos['categoria_alta_id'] ?? null))
                            <div class="mt-1 flex items-center gap-2">
                                <select id="ingreso-{{ $campo }}" wire:model="datos.{{ $campo }}"
                                    wire:key="catalogo-ingreso-{{ $campo }}-{{ $datos['categoria_alta_id'] ?? 'sin-categoria' }}"
                                    @required(! $corrigiendo || ! $sinCategoria || $campo === 'tipo_equipo')
                                    @disabled($sinCategoria && blank($nombreGuardado))
                                    aria-describedby="error-{{ $campo }}" @if ($errors->has('datos.'.$campo)) aria-invalid="true" @endif class="profile-input rounded-full min-w-0">
                                    <option value="">{{ $sinCategoria ? 'Selecciona una categoría primero' : ($campo === 'tipo_equipo' ? 'Selecciona un tipo de equipo' : 'Selecciona una marca') }}</option>
                                    @if (filled($nombreGuardado) && $nombreGuardado === ($datos[$campo] ?? null) && ! in_array($nombreGuardado, $opcionesCatalogo[$campo], true))
                                        <option wire:key="{{ $campo }}-guardado" value="{{ $nombreGuardado }}">{{ $nombreGuardado }} (valor guardado)</option>
                                    @endif
                                    @foreach ($opcionesCatalogo[$campo] as $nombre)
                                        <option wire:key="{{ $campo }}-catalogo-{{ $nombre }}" value="{{ $nombre }}">{{ $nombre }}</option>
                                    @endforeach
                                </select>
                                <x-catalogo-rapido-boton :tipo="$campo" :titulo="$campo === 'tipo_equipo' ? 'Nuevo tipo de equipo' : 'Nueva marca'" :deshabilitado="$sinCategoria" />
                            </div>
                        @else
                            <input id="ingreso-{{ $campo }}" type="text" wire:model="datos.{{ $campo }}" maxlength="{{ $longitud }}" placeholder="{{ $ejemplo }}" @required($altaEnIngreso)
                                aria-describedby="error-{{ $campo }}" @if ($errors->has('datos.'.$campo)) aria-invalid="true" @endif class="profile-input rounded-full mt-1">
                        @endif
                        @if ($equipoId === null)
                            <p id="error-{{ $campo }}" class="mt-1 text-sm text-red-700">@error('datos.'.$campo) {{ $message }} @enderror</p>
                        @endif
                    </div>
                @endforeach
                <fieldset class="space-y-1" aria-describedby="error-condicion">
                    <legend class="text-sm font-medium text-ink">Condición del equipo <span aria-hidden="true" class="text-red-700">*</span></legend>
                    <div class="flex min-h-12 flex-wrap items-center gap-4">
                        @foreach (\App\Models\IngresoTaller::CONDICIONES as $condicion)
                            <label class="inline-flex items-center gap-2 text-sm text-ink">
                                <input type="radio" name="condicion_equipo" value="{{ $condicion }}" wire:model="datos.condicion_equipo" required class="size-4 accent-accent"> {{ $condicion }}
                            </label>
                        @endforeach
                    </div>
                    <p id="error-condicion" class="text-sm text-red-700">@error('datos.condicion_equipo') {{ $message }} @enderror</p>
                </fieldset>
            </div>
        </div>
    @endif
</section>

<section aria-labelledby="estado-ingreso" class="rounded-xl border border-line bg-surface p-4 sm:p-6">
    <div class="flex items-start gap-3">
        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-accent-soft text-accent"><x-icon name="tools" class="size-4" /></span>
        <div>
            <h2 id="estado-ingreso" class="font-semibold text-ink">3. Estado físico y motivo</h2>
            <p class="text-sm text-muted">Documenta las condiciones al momento de la recepción</p>
        </div>
    </div>
    <div class="mt-4 space-y-4">
        <fieldset class="space-y-2" aria-describedby="error-estado-fisico">
            <legend class="text-sm font-medium text-ink">Estado físico del equipo <span aria-hidden="true" class="text-red-700">*</span></legend>
            <div class="flex flex-wrap gap-x-5 gap-y-3">
                @foreach (\App\Models\IngresoTaller::ESTADOS_FISICOS as $estado)
                    <label class="inline-flex items-center gap-2 text-sm text-ink">
                        <input type="radio" name="estado_fisico" value="{{ $estado }}" wire:model="datos.estado_fisico" required class="size-4 accent-accent"> {{ $estado }}
                    </label>
                @endforeach
            </div>
            <p id="error-estado-fisico" class="text-sm text-red-700">@error('datos.estado_fisico') {{ $message }} @enderror</p>
        </fieldset>
        @foreach ([
            'observaciones' => ['Observaciones del equipo', 'Describe golpes, rayones o accesorios entregados.'],
            'motivo' => ['Falla reportada o servicio solicitado', 'Describe el problema o el servicio que solicita la persona.'],
        ] as $campo => [$etiqueta, $ejemplo])
            <div>
                <label for="ingreso-{{ $campo }}" class="block text-sm font-medium text-ink">
                    {{ $etiqueta }} @if ($campo === 'motivo' || $altaEnIngreso)<span aria-hidden="true" class="text-red-700">*</span>@endif
                </label>
                <textarea id="ingreso-{{ $campo }}" wire:model="datos.{{ $campo }}" rows="{{ $campo === 'motivo' ? 3 : 2 }}" placeholder="{{ $ejemplo }}" maxlength="{{ $altaEnIngreso && $campo === 'observaciones' ? 2000 : 3000 }}" @required($campo === 'motivo' || $altaEnIngreso)
                    aria-describedby="error-{{ $campo }}" @if ($errors->has('datos.'.$campo)) aria-invalid="true" @endif class="profile-input mt-1 resize-y"></textarea>
                <p id="error-{{ $campo }}" class="mt-1 text-sm text-red-700">@error('datos.'.$campo) {{ $message }} @enderror</p>
            </div>
        @endforeach
    </div>
</section>

<section aria-labelledby="autorizacion-ingreso" class="rounded-xl border border-line bg-surface p-4 sm:p-6">
    <div class="flex items-start gap-3">
        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-accent-soft text-accent"><x-icon name="edit" class="size-4" /></span>
        <div>
            <h2 id="autorizacion-ingreso" class="font-semibold text-ink">4. Autorización y firma</h2>
            <p class="text-sm text-muted">Consentimiento para la revisión técnica</p>
        </div>
    </div>
    <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <div>
            <label for="autoriza-ingreso" class="block text-sm font-medium text-ink">Nombre de quien autoriza la revisión</label>
            <input id="autoriza-ingreso" type="text" wire:model="datos.autorizado_por" maxlength="255" placeholder="Nombre completo" required aria-describedby="error-autoriza-ingreso" @if ($errors->has('datos.autorizado_por')) aria-invalid="true" @endif class="profile-input rounded-full mt-1">
            <p id="error-autoriza-ingreso" class="mt-1 text-sm text-red-700">@error('datos.autorizado_por') {{ $message }} @enderror</p>
        </div>
        <fieldset class="space-y-1" aria-describedby="error-respaldo">
            <legend class="text-sm font-medium text-ink">¿Autoriza un respaldo de los datos? <span aria-hidden="true" class="text-red-700">*</span></legend>
            <div class="flex min-h-12 flex-wrap items-center gap-4">
                <label class="inline-flex items-center gap-2 text-sm text-ink"><input type="radio" name="autoriza_respaldo" value="1" wire:model="datos.autoriza_respaldo" required class="size-4 accent-accent"> Sí</label>
                <label class="inline-flex items-center gap-2 text-sm text-ink"><input type="radio" name="autoriza_respaldo" value="0" wire:model="datos.autoriza_respaldo" required class="size-4 accent-accent"> No</label>
            </div>
            <p id="error-respaldo" class="text-sm text-red-700">@error('datos.autoriza_respaldo') {{ $message }} @enderror</p>
        </fieldset>
    </div>
    <p class="mt-4 flex items-center gap-2 rounded-lg bg-canvas px-3 py-2 text-sm text-muted">
        <x-icon name="audit" class="size-4" />
        La persona que autoriza la revisión debe firmar la hoja impresa.
    </p>
</section>
