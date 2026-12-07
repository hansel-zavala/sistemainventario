<dialog wire:key="modal-servicio-{{ $token }}" wire:ignore.self x-data x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarServicio.click()" aria-labelledby="titulo-servicio"
    class="m-auto max-h-none w-[calc(100%-1.5rem)] max-w-3xl overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-xl backdrop:bg-black/50 sm:w-[calc(100%-2rem)]">
    <form wire:submit="guardar" novalidate class="flex max-h-[calc(100dvh-1.5rem-2px)] flex-col sm:max-h-[calc(100dvh-2rem-2px)]">
        <header class="flex shrink-0 items-center gap-3 border-b border-line px-4 py-3 sm:px-5">
            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-accent-soft text-accent"><x-icon name="audit" /></span>
            <h2 id="titulo-servicio" class="min-w-0 grow text-lg font-semibold">Nueva hoja de servicio</h2>
            <button type="button" x-ref="cerrarServicio" wire:click="cerrarHoja" wire:loading.attr="disabled" wire:target="guardar"
                aria-label="Cerrar hoja de servicio" class="icon-button rounded-full"><x-icon name="close" class="size-4" /></button>
        </header>

        <div class="min-h-0 space-y-5 overflow-y-auto overscroll-contain p-4 sm:px-5">
            <section aria-labelledby="origen-servicio" class="rounded-xl border border-line bg-canvas/60 p-3 sm:p-4">
                <h3 id="origen-servicio" class="text-sm font-semibold">Ingreso relacionado <span class="font-normal text-muted">· Opcional</span></h3>
                @if ($ingreso)
                    <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                        <p>Datos precargados del ingreso <strong>{{ $ingreso->folio }}</strong>.</p>
                        <button type="button" wire:click="quitarIngreso" class="secondary-button rounded-full">Quitar vínculo</button>
                    </div>
                @else
                    <label for="servicio-buscar-ingreso" class="mt-2 block text-xs text-muted">Busca por folio para traer los datos del equipo.</label>
                    <input id="servicio-buscar-ingreso" type="search" wire:model.live.debounce.300ms="buscarIngreso" maxlength="30"
                        x-on:keydown.enter.prevent class="profile-input mt-1 max-w-sm" placeholder="Ej. T-0003">
                    @if (filled($buscarIngreso))
                        <ul class="mt-2 space-y-1">
                            @forelse ($resultados as $resultado)
                                <li wire:key="resultado-servicio-{{ $resultado->id }}">
                                    <button type="button" wire:click="seleccionarIngreso({{ $resultado->id }})" wire:loading.attr="disabled"
                                        class="w-full cursor-pointer rounded-lg border border-line bg-surface px-3 py-2 text-left text-sm hover:bg-accent-soft">
                                        <span class="font-semibold text-accent">{{ $resultado->folio }}</span> · {{ $resultado->tipo_equipo }} · {{ $resultado->departamento_nombre }}
                                    </button>
                                </li>
                            @empty
                                <li class="text-sm text-muted">No se encontraron ingresos emitidos.</li>
                            @endforelse
                        </ul>
                    @endif
                @endif
            </section>

            @foreach ([
                'Entrega' => ['departamento' => ['Departamento', 'text', 255, true], 'usuario' => ['Nombre del usuario', 'text', 255, true], 'entrega_en' => ['Fecha y hora de entrega', 'datetime-local', null, true]],
                'Equipo' => ['tipo_aparato' => ['Tipo de aparato', 'text', 100, false], 'marca' => ['Marca', 'text', 100, false], 'modelo' => ['Modelo', 'text', 100, false], 'numero_inventario' => ['Número de inventario', 'text', 100, false], 'numero_serie' => ['Número de serie', 'text', 100, false], 'descripcion_equipo' => ['Descripción del equipo', 'textarea', 2000, false]],
                'Atención técnica' => ['falla_reportada' => ['Falla reportada por el usuario', 'textarea', 3000, false], 'accesorios' => ['Accesorios o periféricos entregados', 'textarea', 2000, false], 'trabajo_realizado' => ['Trabajo realizado por Informática', 'textarea', 3000, true], 'tecnico_asignado' => ['Técnico asignado', 'text', 255, true]],
                'Recepción y firmas' => ['recibido_por' => ['Recibido por', 'text', 255, false], 'recepcion_en' => ['Fecha y hora de recepción', 'datetime-local', null, false]],
            ] as $seccion => $campos)
                <fieldset wire:key="seccion-servicio-{{ $loop->index }}" class="min-w-0 rounded-xl border border-line px-3 pb-3 sm:px-4 sm:pb-4">
                    <legend class="px-1 text-sm font-semibold">{{ $seccion }}</legend>
                    <div class="mt-1 grid gap-x-4 gap-y-3 sm:grid-cols-2">
                        @foreach ($campos as $campo => [$etiqueta, $tipo, $maximo, $obligatorio])
                            <div wire:key="campo-servicio-{{ $campo }}" @class(['min-w-0', 'sm:col-span-2' => $tipo === 'textarea'])>
                                <label for="servicio-{{ $campo }}" class="block text-sm font-medium">{{ $etiqueta }} @if ($obligatorio)<span aria-hidden="true" class="text-red-700">*</span>@endif</label>
                                @if ($tipo === 'textarea')
                                    <textarea id="servicio-{{ $campo }}" wire:model="datos.{{ $campo }}" rows="2" maxlength="{{ $maximo }}"
                                        @required($obligatorio) aria-describedby="error-servicio-{{ $campo }}"
                                        @if ($errors->has('datos.'.$campo)) aria-invalid="true" @endif class="profile-input mt-1"></textarea>
                                @else
                                    <input id="servicio-{{ $campo }}" type="{{ $tipo }}" wire:model="datos.{{ $campo }}"
                                        @if ($maximo) maxlength="{{ $maximo }}" @endif @required($obligatorio)
                                        aria-describedby="error-servicio-{{ $campo }}" @if ($errors->has('datos.'.$campo)) aria-invalid="true" @endif class="profile-input mt-1">
                                @endif
                                <p id="error-servicio-{{ $campo }}" class="text-sm text-red-700">@error('datos.'.$campo) {{ $message }} @enderror</p>
                            </div>
                        @endforeach
                    </div>
                    @if ($loop->last)
                        <p class="mt-3 text-xs text-muted">Las copias incluyen espacio para la firma del técnico, la firma y sello de quien recibe y la firma de la jefatura de Informática.</p>
                    @endif
                </fieldset>
            @endforeach
        </div>

        <footer class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t border-line bg-surface px-4 py-3 sm:px-5">
            <p class="text-xs text-muted"><span aria-hidden="true" class="text-red-700">*</span> Campos obligatorios</p>
            <button type="submit" wire:loading.attr="disabled" wire:target="guardar, seleccionarIngreso" class="primary-button ml-auto rounded-full">
                <x-icon name="save" class="size-4" /> Guardar hoja de servicio
            </button>
        </footer>
    </form>
</dialog>
