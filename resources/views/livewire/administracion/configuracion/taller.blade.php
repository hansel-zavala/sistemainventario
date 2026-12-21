<div class="appearance-settings flex w-full flex-col gap-4 text-ink sm:gap-6">
    <x-page-header section="Configuración" title="Configuración del taller" icon="tools" />

    <div class="appearance-columns">
        <x-administracion.configuracion-nav actual="taller" />

        <section aria-label="Editar configuración del taller" class="min-w-0 rounded-2xl border border-line bg-surface p-4 sm:p-5">
            <form wire:submit="guardar" class="grid gap-5">
                @if ($heredado)
                    <p class="text-sm text-muted">El formulario toma el encabezado general como punto de partida.</p>
                @endif

                <div class="grid gap-5 lg:grid-cols-2">
                    <div class="grid content-start gap-4">
                        @include('livewire.administracion.configuracion.campos-encabezado')

                        <div>
                            <label for="taller-nombre-jefe" class="text-sm font-semibold">Nombre del jefe del departamento</label>
                            <input id="taller-nombre-jefe" type="text" maxlength="{{ \App\Services\Taller\ConfiguracionTaller::MAX_NOMBRE_JEFE }}"
                                wire:model.live.debounce.350ms="nombreJefe"
                                class="mt-1 block min-h-11 w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm"
                                aria-describedby="taller-nombre-jefe-ayuda @error('nombreJefe') taller-nombre-jefe-error @enderror"
                                @error('nombreJefe') aria-invalid="true" @enderror>
                            <p id="taller-nombre-jefe-ayuda" class="mt-1 text-sm text-muted">Firma de la hoja de servicio, el diagnóstico y el pase de salida.</p>
                            @error('nombreJefe')
                                <p id="taller-nombre-jefe-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="taller-cargo-firmante" class="text-sm font-semibold">Cargo del firmante</label>
                            <input id="taller-cargo-firmante" type="text" maxlength="{{ \App\Services\Taller\ConfiguracionTaller::MAX_CARGO_FIRMANTE }}"
                                wire:model.live.debounce.350ms="cargoFirmante"
                                class="mt-1 block min-h-11 w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm"
                                aria-describedby="taller-cargo-firmante-ayuda @error('cargoFirmante') taller-cargo-firmante-error @enderror"
                                @error('cargoFirmante') aria-invalid="true" @enderror>
                            <p id="taller-cargo-firmante-ayuda" class="mt-1 text-sm text-muted">Si lo dejas vacío, cada documento usará su rótulo habitual de Jefatura.</p>
                            @error('cargoFirmante')
                                <p id="taller-cargo-firmante-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <figure class="min-w-0 self-start rounded-xl border border-line bg-canvas p-4">
                        <figcaption class="mb-3 text-sm font-semibold">Vista previa</figcaption>
                        @include('livewire.administracion.configuracion.vista-previa-encabezado')
                        <div class="mt-4 border-t border-line pt-4 text-sm wrap-anywhere">
                            @if (filled(trim($nombreJefe)))
                                <p class="font-semibold">{{ trim($nombreJefe) }}</p>
                            @endif
                            <p class="text-muted">{{ filled(trim($cargoFirmante)) ? trim($cargoFirmante) : 'Jefatura de Informática' }}</p>
                        </div>
                    </figure>
                </div>

                <div class="flex justify-end border-t border-line pt-4">
                    <button type="submit" class="primary-button rounded-full" wire:loading.attr="disabled" wire:target="logo,guardar">
                        <x-icon name="save" class="size-4" />
                        Guardar configuración
                    </button>
                </div>
            </form>

            <form wire:submit="guardarConsecutivos" aria-labelledby="taller-numeracion" class="mt-6 grid gap-4 border-t border-line pt-5">
                <div>
                    <h2 id="taller-numeracion" class="text-lg font-semibold">Numeración de documentos</h2>
                    <p class="mt-1 text-sm text-muted">Escribe el próximo número de las series que quieras cambiar. Cada número debe superar el folio más alto ya emitido en su serie.</p>
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    @foreach (\App\Services\Taller\ConsecutivosTaller::SERIES as $serie => $etiqueta)
                        <div wire:key="taller-consecutivo-{{ $serie }}" class="min-w-0">
                            <label for="taller-consecutivo-{{ $serie }}" class="text-sm font-semibold">{{ $etiqueta }}</label>
                            <input id="taller-consecutivo-{{ $serie }}" type="text" inputmode="numeric" maxlength="18"
                                wire:model="consecutivos.{{ $serie }}"
                                class="mt-1 block min-h-11 w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm"
                                aria-describedby="taller-proximo-{{ $serie }} @error('consecutivos.'.$serie) taller-error-{{ $serie }} @enderror"
                                @error('consecutivos.'.$serie) aria-invalid="true" @enderror>
                            <p id="taller-proximo-{{ $serie }}" class="mt-1 text-sm text-muted">
                                Próximo folio {{ \App\Services\Taller\ConsecutivosTaller::formatear($serie, $proximosConsecutivos[$serie]) }}
                            </p>
                            @error('consecutivos.'.$serie)
                                <p id="taller-error-{{ $serie }}" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="primary-button rounded-full" wire:loading.attr="disabled" wire:target="guardarConsecutivos">
                        <x-icon name="save" class="size-4" />
                        Guardar consecutivos
                    </button>
                </div>
            </form>
        </section>
    </div>
</div>
