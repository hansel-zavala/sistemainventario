@include('livewire.taller.ingresos.avisos')

@if ($editable)
    @if ($corrigiendo)
        <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">Al guardar cambios en la hoja, imprime la nueva revisión para que la persona la firme.</p>
    @endif
    <form wire:submit="emitir" class="space-y-5" novalidate>
        @include('livewire.taller.ingresos.campos')

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
            <p class="text-xs text-muted"><span class="text-red-700">*</span> Campos obligatorios para emitir la hoja</p>
            <div class="flex w-full flex-wrap items-center gap-2 sm:ml-auto sm:w-auto">
                @if ($corrigiendo)
                    <button type="button" wire:click="cancelarCorreccion" class="secondary-button grow sm:grow-0">Cancelar corrección</button>
                @else
                    <button type="button" wire:click="guardarBorrador" wire:loading.attr="disabled" class="secondary-button grow sm:grow-0">
                        <x-icon name="save" class="size-4" />
                        Guardar borrador
                    </button>
                @endif
                <button type="submit" wire:loading.attr="disabled" class="primary-button grow sm:grow-0">
                    <x-icon name="audit" class="size-4" />
                    {{ $corrigiendo ? 'Guardar corrección' : 'Emitir hoja de ingreso' }}
                </button>
            </div>
        </div>
    </form>
@else
    <section aria-labelledby="documento-ingreso" class="rounded-xl border border-line bg-surface p-4 sm:p-6">
        <h2 id="documento-ingreso" class="text-lg font-semibold text-ink">Hoja de ingreso</h2>
        <dl class="mt-4 grid gap-x-5 gap-y-4 text-sm sm:grid-cols-2">
            @foreach ([
                'Fecha y hora de ingreso' => $ingreso->fecha_ingreso?->format('d/m/Y H:i'),
                'Departamento de procedencia' => $ingreso->departamento_nombre,
                'Entregado por' => $ingreso->entregado_por,
                'Técnico que recibe' => $ingreso->tecnico_nombre,
                'Categoría' => $ingreso->categoria_nombre ?? $ingreso->categoria?->nombre,
                'Tipo de equipo' => $ingreso->tipo_equipo,
                'Marca' => $ingreso->marca,
                'Modelo' => $ingreso->modelo,
                'Número de inventario' => $ingreso->numero_inventario,
                'Número de serie' => $ingreso->numero_serie,
                'Color' => $ingreso->color,
                'Condición' => $ingreso->condicion_equipo,
                'Estado físico' => $ingreso->estado_fisico,
                'Autoriza la revisión' => $ingreso->autorizado_por,
                'Permiso para respaldar datos' => $ingreso->autoriza_respaldo ? 'Sí' : 'No',
                ...($ingreso->firmado_en ? ['Fecha de firma' => $ingreso->firmado_en->format('d/m/Y H:i')] : []),
            ] as $label => $value)
                <div>
                    <dt class="font-bold text-ink">{{ $label }}</dt>
                    <dd class="mt-0.5 wrap-anywhere text-ink">{{ filled($value) ? $value : 'Sin registrar' }}</dd>
                </div>
            @endforeach
        </dl>
        <dl class="mt-4 space-y-4 border-t border-neutral-200 pt-4 text-sm">
            <div>
                <dt class="font-bold text-ink">Observaciones del equipo</dt>
                <dd class="mt-0.5 wrap-anywhere whitespace-pre-wrap text-ink">{{ filled($ingreso->observaciones) ? $ingreso->observaciones : 'Sin observaciones' }}</dd>
            </div>
            <div>
                <dt class="font-bold text-ink">Falla reportada o servicio solicitado</dt>
                <dd class="mt-0.5 wrap-anywhere whitespace-pre-wrap text-ink">{{ $ingreso->motivo }}</dd>
            </div>
        </dl>
        <div class="mt-5 flex flex-wrap gap-2">
            <a href="{{ route('taller.ingresos.imprimir', $ingreso) }}" @if ($enModal) target="_blank" rel="noopener" @endif class="primary-button">Imprimir hoja</a>
            @if ($ingreso->firmado())
                <a href="{{ route('taller.ingresos.firmado', $ingreso) }}" class="secondary-button">Descargar hoja firmada</a>
            @else
                <button type="button" wire:click="corregir" wire:loading.attr="disabled" class="secondary-button">Corregir ingreso</button>
            @endif
        </div>
    </section>

    @unless ($ingreso->firmado())
        <form wire:submit="adjuntarFirma" aria-labelledby="firma-ingreso" class="rounded-xl border border-line bg-surface p-4 sm:p-6" novalidate>
            <h2 id="firma-ingreso" class="text-lg font-semibold text-ink">Adjuntar hoja firmada</h2>
            <p id="tipos-firma" class="mt-1 text-sm text-muted">Sube una foto JPG o PNG, o un PDF de hasta 10 MB.</p>
            <label for="archivo-firmado" class="mt-4 block text-sm font-medium text-ink">Copia firmada</label>
            <input id="archivo-firmado" type="file" wire:model="archivo" accept=".pdf,.jpg,.jpeg,.png" aria-describedby="tipos-firma error-archivo"
                @if ($errors->has('archivo')) aria-invalid="true" @endif
                class="mt-1 block w-full text-sm text-ink file:mr-3 file:rounded-md file:border-0 file:bg-accent-soft file:px-3 file:py-2 file:font-semibold file:text-accent">
            <p id="error-archivo" class="mt-1 text-sm text-red-700">@error('archivo') {{ $message }} @enderror</p>
            <label class="mt-4 flex items-start gap-2 text-sm text-ink">
                <input type="checkbox" wire:model="confirmarFirma" aria-describedby="error-confirmar-firma" @if ($errors->has('confirmarFirma')) aria-invalid="true" @endif class="mt-0.5 size-4 accent-accent">
                La copia contiene la firma y corresponde al folio {{ $ingreso->folio }}, revisión {{ $ingreso->revision }}.
            </label>
            <p id="error-confirmar-firma" class="mt-1 text-sm text-red-700">@error('confirmarFirma') {{ $message }} @enderror</p>
            <button type="submit" wire:loading.attr="disabled" class="primary-button mt-4">Guardar hoja firmada</button>
            <p wire:loading wire:target="archivo" role="status" class="mt-2 text-sm text-muted">Cargando archivo…</p>
        </form>
    @endunless

    @if ($puedeVincular)
        <section aria-labelledby="vincular-equipo" class="rounded-xl border border-line bg-surface p-4 sm:p-6">
            <h2 id="vincular-equipo" class="text-lg font-semibold text-ink">Vincular equipo a Inventario</h2>
            @if ($altaAnterior)
                @include('livewire.taller.ingresos.alta-ingreso')
            @else
                <p class="mt-1 text-sm text-muted">Selecciona el mismo equipo si ya tiene una ficha en Inventario o da de alta su ficha desde aquí.</p>
                <label for="buscar-vinculo" class="mt-4 block text-sm font-medium text-ink">Buscar por número de inventario</label>
                <input id="buscar-vinculo" type="search" wire:model.live.debounce.300ms="buscarVinculo" maxlength="100" class="profile-input rounded-full mt-1 max-w-md">
                @include('livewire.taller.ingresos.resultados-equipo', ['resultados' => $resultadosVinculo, 'consulta' => $buscarVinculo, 'accion' => 'seleccionarVinculo'])
                @if ($equipoVinculo)
                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        <p class="text-sm text-ink">Equipo seleccionado <strong>{{ $equipoVinculo->numero_inventario }}</strong></p>
                        <button type="button" wire:click="vincularInventario" wire:loading.attr="disabled" class="secondary-button">Confirmar vínculo</button>
                    </div>
                @endif
                <button type="button" wire:click="abrirAlta" wire:loading.attr="disabled" class="secondary-button mt-4">Dar de alta en Inventario</button>
            @endif
            @error('vinculo') <p role="alert" class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
        </section>
    @elseif ($equipoVinculado)
        <p class="rounded-lg border border-line bg-surface px-4 py-3 text-sm text-muted">Vinculado en Inventario al equipo <strong class="text-ink">{{ $equipoVinculado->numero_inventario }}</strong>.</p>
    @endif

    <section aria-labelledby="historial-ingreso" class="rounded-xl border border-line bg-surface p-4 sm:p-6">
        <h2 id="historial-ingreso" class="mb-4 text-lg font-semibold text-ink">Historial técnico del equipo</h2>
        @include('livewire.taller.ingresos.historial', ['historial' => $historial, 'mensajeVacio' => 'Este equipo aún no tiene otros ingresos de Taller.'])
    </section>
@endif
