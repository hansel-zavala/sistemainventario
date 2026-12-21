<div class="appearance-settings flex w-full flex-col gap-4 text-ink sm:gap-6">
    <x-page-header section="Configuración" title="Encabezado de exportación" icon="settings" />

    <div class="appearance-columns">
        <x-administracion.configuracion-nav actual="encabezado-exportacion" />

        <section aria-label="Editar encabezado de exportación" class="min-w-0 rounded-2xl border border-line bg-surface p-4 sm:p-5">
            <form wire:submit="guardar" aria-describedby="encabezado-alcance" class="grid gap-5">
                <div class="grid gap-5 lg:grid-cols-2">
                    <div class="grid content-start gap-4">
                        <div>
                            <label for="encabezado-logo" class="text-sm font-semibold">Logo institucional</label>
                            <input id="encabezado-logo" type="file" wire:model="logo" accept="image/png,image/jpeg"
                                class="mt-1 block w-full rounded-xl border border-line p-2 text-sm file:mr-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-accent-soft file:px-3 file:py-2 file:text-accent-ink"
                                aria-describedby="encabezado-logo-ayuda @error('logo') encabezado-logo-error @enderror"
                                @error('logo') aria-invalid="true" @enderror>
                            <p id="encabezado-logo-ayuda" class="mt-1 text-sm text-muted">PNG o JPEG, hasta 512 KB y 1200 × 1200 píxeles.</p>
                            <p wire:loading wire:target="logo" role="status" class="mt-1 text-sm text-muted">Cargando imagen…</p>
                            @error('logo')
                                <p id="encabezado-logo-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="encabezado-texto" class="text-sm font-semibold">Texto institucional</label>
                            @php($errorTexto = $errors->first('texto') ?: ($errors->first('lineas') ?: $errors->first('lineas.*')))
                            <textarea id="encabezado-texto" rows="6" maxlength="1200" wire:model.live.debounce.350ms="texto"
                                class="mt-1 block w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm"
                                aria-describedby="encabezado-texto-ayuda {{ $errorTexto ? 'encabezado-texto-error' : '' }}"
                                @if ($errorTexto) aria-invalid="true" @endif></textarea>
                            <p id="encabezado-texto-ayuda" class="mt-1 text-sm text-muted">Escribe un dato por línea, hasta ocho líneas de 120 caracteres cada una.</p>
                            @if ($errorTexto)
                                <p id="encabezado-texto-error" role="alert" class="mt-1 text-sm text-red-700">{{ $errorTexto }}</p>
                            @endif
                        </div>
                    </div>

                    <figure class="min-w-0 self-start rounded-xl border border-line bg-canvas p-4">
                        <figcaption class="mb-3 text-sm font-semibold">Vista previa</figcaption>
                        <div class="flex items-start gap-3 rounded-lg bg-white p-3 text-[#243746]">
                            <img src="{{ $imagen }}" alt="" width="54" height="54" class="size-[54px] shrink-0 object-contain">
                            <div class="min-w-0 text-sm wrap-anywhere">
                                @foreach ($lineas as $linea)
                                    <p @if ($loop->first) class="font-bold" @endif>{{ $linea }}</p>
                                @endforeach
                            </div>
                        </div>
                    </figure>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                    <p id="encabezado-alcance" class="max-w-prose text-sm text-muted">
                        Al guardar, el encabezado se actualizará en las próximas exportaciones de Inventario (Equipos tecnológicos, Herramientas, Insumos, Tinta y Recargas de tinta),
                        Movimientos (Entradas, Salidas, Préstamos y Devoluciones), Catálogos (Categorías, Tipos de equipo, Marcas, Departamentos y Unidades de medida)
                        e Historial de movimientos. En Taller, también se aplicará a las exportaciones de Atención, Ingresos, Servicio, Diagnóstico y Pases de salida, y a las hojas individuales que se generen.
                        En Reportes, se aplicará a Excel, PDF y la vista de impresión.
                        En Administración, se aplicará a las exportaciones de Usuarios y Auditoría del sistema.
                    </p>
                    <button type="submit" class="primary-button rounded-full" wire:loading.attr="disabled" wire:target="logo,guardar">
                        <x-icon name="save" class="size-4" />
                        Guardar encabezado
                    </button>
                </div>
            </form>
        </section>
    </div>
</div>
