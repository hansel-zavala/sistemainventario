<div class="appearance-settings flex w-full flex-col gap-4 text-ink sm:gap-6">
    <x-page-header section="Configuración" title="Encabezado de exportación" icon="settings" />

    <div class="appearance-columns">
        <x-administracion.configuracion-nav actual="encabezado-exportacion" />

        <section aria-label="Editar encabezado de exportación" class="min-w-0 rounded-2xl border border-line bg-surface p-4 sm:p-5">
            <form wire:submit="guardar" aria-describedby="encabezado-alcance" class="grid gap-5">
                <div class="grid gap-5 lg:grid-cols-2">
                    <div class="grid content-start gap-4">
                        @include('livewire.administracion.configuracion.campos-encabezado')
                    </div>

                    <figure class="min-w-0 self-start rounded-xl border border-line bg-canvas p-4">
                        <figcaption class="mb-3 text-sm font-semibold">Vista previa</figcaption>
                        @include('livewire.administracion.configuracion.vista-previa-encabezado')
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
