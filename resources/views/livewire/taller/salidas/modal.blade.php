<dialog wire:key="{{ $paseEditando ? 'editar-pase-'.$paseEditando->id : 'nuevo-pase-'.$servicio->id }}" wire:ignore.self x-data x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarPase.click()" aria-labelledby="titulo-pase"
    class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-[43rem] overflow-y-auto rounded-2xl border border-line bg-surface p-4 text-ink shadow-xl backdrop:bg-overlay sm:px-5">
    <header class="flex items-center gap-3 border-b border-line pb-3">
        <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-canvas text-accent-ink"><x-icon name="exit" /></span>
        <h2 id="titulo-pase" class="grow text-lg font-semibold">{{ $paseEditando ? 'Editar pase '.$paseEditando->folio() : 'Nuevo pase de salida' }}</h2>
        <button type="button" x-ref="cerrarPase" wire:click="cerrarPase" wire:loading.attr="disabled" wire:target="guardar"
            aria-label="Cerrar pase de salida" class="icon-button rounded-full">
            <x-icon name="close" class="size-4" />
        </button>
    </header>

    @error('pase')
        <p role="alert" class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ $message }}</p>
    @enderror

    <form wire:submit="guardar" class="divide-y divide-line" novalidate>
        <section aria-labelledby="pase-equipo" class="py-5">
            <h3 id="pase-equipo" class="flex items-center gap-2 text-sm font-semibold">
                <x-icon name="monitor" class="size-4 text-muted" /> {{ $servicio ? 'Equipo de la hoja '.$servicio->folio() : 'Datos del equipo' }}
            </h3>
            <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 rounded-xl border border-line bg-canvas p-3 sm:grid-cols-3">
                @foreach (\App\Models\PaseSalida::CAMPOS_EQUIPO as $campo => $etiqueta)
                    <div>
                        <dt class="text-xs text-muted">{{ $etiqueta }}</dt>
                        <dd class="text-sm font-medium wrap-anywhere">{{ filled($datosEquipo[$campo] ?? null) ? $datosEquipo[$campo] : 'Sin registrar' }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <section aria-labelledby="pase-datos" class="py-5">
            <h3 id="pase-datos" class="flex items-center gap-2 text-sm font-semibold"><x-icon name="audit" class="size-4 text-muted" /> Datos de la salida</h3>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                @foreach (['fechaSalida' => ['Fecha de salida', 'date'], 'destino' => ['Destino', 'text'], 'responsable' => ['Responsable del equipo', 'text']] as $campo => [$etiqueta, $tipo])
                    <div>
                        <label for="pase-{{ $campo }}" class="mb-1 block text-sm font-medium text-muted">{{ $etiqueta }} <span aria-hidden="true" class="text-red-600">*</span></label>
                        <input id="pase-{{ $campo }}" type="{{ $tipo }}" wire:model="{{ $campo }}" @if ($tipo === 'text') maxlength="255" @endif required
                            @if ($campo === 'fechaSalida') autofocus @endif
                            @error($campo) aria-invalid="true" aria-describedby="pase-{{ $campo }}-error" @enderror
                            class="min-h-11 w-full rounded-full border border-line bg-surface px-4 py-2 text-sm">
                        @error($campo) <p id="pase-{{ $campo }}-error" class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                    </div>
                @endforeach
                <div>
                    <label for="pase-tecnico" class="mb-1 block text-sm font-medium text-muted">Técnico asignado <span aria-hidden="true" class="text-red-600">*</span></label>
                    <select id="pase-tecnico" wire:model="tecnicoId" required @error('tecnicoId') aria-invalid="true" aria-describedby="pase-tecnico-error" @enderror
                        class="min-h-11 w-full rounded-full border border-line bg-surface px-4 py-2 text-sm">
                        <option value="">Selecciona un técnico</option>
                        @foreach ($tecnicos as $id => $nombre)
                            <option value="{{ $id }}">{{ $nombre }}</option>
                        @endforeach
                    </select>
                    @error('tecnicoId') <p id="pase-tecnico-error" class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="pase-justificacion" class="mb-1 block text-sm font-medium text-muted">Justificación <span aria-hidden="true" class="text-red-600">*</span></label>
                    <textarea id="pase-justificacion" wire:model="justificacion" rows="3" maxlength="1500" required
                        @error('justificacion') aria-invalid="true" aria-describedby="pase-justificacion-error" @enderror
                        class="block w-full rounded-2xl border border-line bg-surface px-4 py-2 text-sm"></textarea>
                    @error('justificacion') <p id="pase-justificacion-error" class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <footer class="flex flex-wrap items-center justify-between gap-3 pt-4">
            <p class="text-xs text-muted"><span class="text-red-600">*</span> Campos obligatorios</p>
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="cerrarPase" wire:loading.attr="disabled" wire:target="guardar" class="secondary-button rounded-full">Cancelar</button>
                <button type="submit" wire:loading.attr="disabled" class="primary-button rounded-full">
                    <x-icon name="save" class="size-4" />
                    <span wire:loading.remove wire:target="guardar">{{ $paseEditando ? 'Guardar cambios' : 'Emitir pase' }}</span>
                    <span wire:loading wire:target="guardar">{{ $paseEditando ? 'Guardando…' : 'Emitiendo…' }}</span>
                </button>
            </div>
        </footer>
    </form>
</dialog>
