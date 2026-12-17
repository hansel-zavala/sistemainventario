<dialog wire:key="firma-{{ $firmaId }}" wire:ignore.self x-data x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrar.click()" aria-labelledby="firma-titulo"
    class="m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-xl overflow-y-auto rounded-2xl border border-line bg-surface text-ink shadow-2xl backdrop:bg-overlay">
    <form wire:submit="adjuntarFirma">
        <header class="border-b border-line p-5">
            <h2 id="firma-titulo" class="text-lg font-semibold">Firmas del préstamo #{{ $firmaId }}</h2>
            <p class="mt-1 text-sm text-muted wrap-anywhere">{{ $reserva->persona_recibe }} · Devolución prevista el {{ $reserva->fecha_prevista_devolucion->format('d/m/Y h:i A') }}</p>
        </header>
        <div class="space-y-4 p-5 text-sm">
            <p>Los artículos están reservados. Antes de entregarlos, imprima la hoja y solicite ambas firmas.</p>
            <a class="secondary-button" target="_blank" rel="noopener" href="{{ route('movimientos.prestamos.imprimir', $reserva) }}">Imprimir hoja de compromiso</a>
            <div>
                <label for="firma-archivo" class="block font-semibold">Hoja firmada <span aria-hidden="true" class="text-red-700">*</span></label>
                <p id="archivo-ayuda" class="my-1 text-xs text-muted">PDF, JPG o PNG de hasta 10 MB. Si hay varias páginas, adjunte un solo PDF.</p>
                <input id="firma-archivo" type="file" wire:model="archivo" accept=".pdf,.jpg,.jpeg,.png" required
                    aria-describedby="archivo-ayuda @error('archivo') archivo-error @enderror" @error('archivo') aria-invalid="true" @enderror
                    class="min-h-11 w-full rounded-lg border border-line p-2 file:mr-2 file:text-accent">
                <span role="status" wire:loading wire:target="archivo">Subiendo archivo…</span>
                @error('archivo') <p id="archivo-error" role="alert" class="mt-1 text-red-700">{{ $message }}</p> @enderror
            </div>
            <label class="flex items-start gap-2">
                <input type="checkbox" wire:model="confirmarFirma" required class="mt-1 size-4 shrink-0 accent-accent"
                    @error('confirmarFirma') aria-invalid="true" aria-describedby="confirmacion-error" @enderror>
                Confirmo que la hoja corresponde a este préstamo y contiene las firmas de quien recibe y del jefe de Informática.
            </label>
            @error('confirmarFirma') <p id="confirmacion-error" role="alert" class="text-red-700">{{ $message }}</p> @enderror
        </div>
        <footer class="flex flex-wrap items-center gap-3 border-t border-line p-5 text-sm">
            <button type="button" wire:loading.attr="disabled" class="min-h-11 text-(--notice-error)" aria-haspopup="dialog"
                data-record="Préstamo #{{ $firmaId }} · {{ $reserva->persona_recibe }}"
                x-on:click="$dispatch('confirm-action', { type: 'cancelReservation', record: $el.dataset.record, run: () => $wire.cancelarReserva() })">
                Cancelar reserva
            </button>
            <button type="button" x-ref="cerrar" wire:click="cerrarFirma" wire:loading.attr="disabled" class="secondary-button ml-auto">Continuar después</button>
            <button type="submit" wire:loading.attr="disabled" class="primary-button">
                <span wire:loading.remove wire:target="adjuntarFirma">Activar préstamo</span>
                <span wire:loading wire:target="adjuntarFirma">Activando…</span>
            </button>
        </footer>
    </form>
</dialog>
