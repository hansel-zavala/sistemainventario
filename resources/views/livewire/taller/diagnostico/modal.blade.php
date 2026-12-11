@php($editando = $datosOriginales !== [])

<dialog wire:key="formulario-diagnostico-{{ $servicio->id }}-{{ (int) $editando }}" wire:ignore.self x-data x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarDiagnostico.click()" aria-labelledby="titulo-diagnostico"
    class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-[43rem] overflow-y-auto rounded-2xl border border-line bg-surface p-4 text-ink shadow-xl backdrop:bg-overlay sm:px-5">
    <header class="flex items-center gap-3 border-b border-line pb-4">
        <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-accent-soft text-accent-ink"><x-icon name="search" /></span>
        <div class="min-w-0 grow">
            <h2 id="titulo-diagnostico" class="text-lg font-semibold">{{ $editando ? 'Editar diagnóstico técnico' : 'Nuevo diagnóstico técnico' }}</h2>
            <p class="mt-0.5 text-xs text-muted">Hoja de servicio {{ $servicio->folio() }} · {{ $departamentoDiagnostico }}</p>
        </div>
        <button type="button" x-ref="cerrarDiagnostico" wire:click="cerrarDiagnostico" wire:loading.attr="disabled" wire:target="guardar"
            aria-label="Cerrar diagnóstico" class="icon-button rounded-full"><x-icon name="close" class="size-4" /></button>
    </header>

    @error('diagnostico')
        <p role="alert" class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ $message }}</p>
    @enderror

    <form wire:submit="guardar" novalidate class="divide-y divide-line">
        <section aria-labelledby="diagnostico-equipo" class="py-5">
            <h3 id="diagnostico-equipo" class="flex items-center gap-2 text-sm font-semibold"><x-icon name="monitor" class="size-4 text-muted" /> Datos del equipo</h3>
            <dl class="mt-3 grid grid-cols-2 gap-3 rounded-xl bg-canvas p-3 sm:grid-cols-3">
                @foreach ($equipoPrecargado as $etiqueta => $valor)
                    <div>
                        <dt class="text-xs text-muted">{{ $etiqueta }}</dt>
                        <dd class="text-sm font-medium wrap-anywhere">{{ filled($valor) ? $valor : 'Sin registrar' }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <section aria-labelledby="diagnostico-revision" class="py-5">
            <h3 id="diagnostico-revision" class="flex items-center gap-2 text-sm font-semibold"><x-icon name="tools" class="size-4 text-muted" /> Revisión técnica</h3>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="diagnostico-fecha" class="block text-sm font-medium">Fecha del diagnóstico <span aria-hidden="true" class="text-red-600">*</span></label>
                    <input id="diagnostico-fecha" type="date" min="1000-01-01" max="9999-12-31" required wire:model="fecha"
                        @error('fecha') aria-invalid="true" aria-describedby="diagnostico-error-fecha" @enderror
                        class="profile-input mt-1 rounded-full">
                    @error('fecha') <p id="diagnostico-error-fecha" class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="diagnostico-tecnico" class="block text-sm font-medium">Técnico asignado <span aria-hidden="true" class="text-red-600">*</span></label>
                    <select id="diagnostico-tecnico" wire:model="tecnicoId" required class="profile-input mt-1 rounded-full"
                        @error('tecnicoId') aria-invalid="true" aria-describedby="diagnostico-error-tecnico" @enderror>
                        @foreach ($tecnicos as $id => $nombre)
                            <option wire:key="diagnostico-tecnico-{{ $id }}" value="{{ $id }}">{{ $nombre }}{{ $id === 'hoja' ? ' (hoja de servicio)' : '' }}</option>
                        @endforeach
                    </select>
                    @error('tecnicoId') <p id="diagnostico-error-tecnico" class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="diagnostico-descripcion-fallo" class="block text-sm font-medium">Descripción del fallo <span aria-hidden="true" class="text-red-600">*</span></label>
                    <textarea id="diagnostico-descripcion-fallo" wire:model="descripcionFallo" rows="4" maxlength="3000" required
                        @error('descripcionFallo') aria-invalid="true" aria-describedby="diagnostico-error-fallo" @enderror
                        class="profile-input mt-1 rounded-2xl"></textarea>
                    @error('descripcionFallo') <p id="diagnostico-error-fallo" class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <footer class="flex flex-wrap items-center justify-between gap-3 pt-4">
            <p class="text-xs text-muted"><span class="text-red-600">*</span> Campos obligatorios</p>
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="cerrarDiagnostico" wire:loading.attr="disabled" wire:target="guardar" class="secondary-button rounded-full">Cancelar</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="guardar" class="primary-button rounded-full">
                    <x-icon name="save" /> {{ $editando ? 'Guardar cambios' : 'Guardar diagnóstico' }}
                </button>
            </div>
        </footer>
    </form>
</dialog>
