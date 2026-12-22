@php
    $pestanas = ['encabezado' => 'Encabezado', 'titulos' => 'Títulos', 'pie' => 'Pie de página', 'tablas' => 'Tablas', 'firmas' => 'Firmas', 'pagina' => 'Página'];
    $pagina = $opciones['pagina'];
    $resumen = [
        'tablas' => ['Plantilla de tabla', ucfirst(str_replace('-', ' ', $opciones['tablas']['plantilla']))],
        'firmas' => ['Firmas manuales', $opciones['firmas']['activas'] ? 'Activadas' : 'Desactivadas'],
        'pagina' => ['Formato de página', ucfirst($pagina['papel']).' · '.$pagina['orientacion']],
    ];
@endphp
<div class="appearance-settings flex w-full flex-col gap-4 text-ink sm:gap-6" x-data="exportDesign"
    x-on:diseno-sincronizado="$nextTick(() => sync())"
    x-on:diseno-restablecido="clearFile()"
    x-on:logo-retirado="clearFile()"
    x-on:beforeunload.window="if (pending) { $event.preventDefault(); $event.returnValue = true }">
    <x-page-header section="Configuración" title="Diseño de exportaciones" icon="printer"
        description="Personaliza la presentación institucional de los documentos generados por el sistema." />
    <div class="appearance-columns">
        <x-administracion.configuracion-nav actual="encabezado-exportacion" />
        <form class="@container min-w-0 rounded-2xl border border-line bg-surface shadow-sm" x-on:submit.prevent="confirm('saveDesign')">
            <img hidden x-ref="saved" x-init="initial = snapshot(); custom = $el.dataset.custom === '1'; savedLogo = $el.src" src="{{ $imagen }}" data-custom="{{ (int) $personalizado }}" data-default="{{ asset('image/escudo-exportacion.png') }}" alt="">
            <div role="tablist" aria-label="Diseño del documento" x-on:keydown="moveTab($event)"
                class="grid grid-cols-2 gap-1 border-b border-line p-2 @md:grid-cols-3 @3xl:flex @3xl:flex-wrap">
                @foreach ($pestanas as $id => $nombre)
                    <button type="button" role="tab" id="tab-{{ $id }}" aria-controls="panel-{{ $id }}"
                        x-bind:aria-selected="tab === '{{ $id }}'" x-bind:tabindex="tab === '{{ $id }}' ? 0 : -1"
                        x-on:click="tab = '{{ $id }}'"
                        class="min-h-11 grow rounded-xl px-2 text-sm font-semibold text-muted hover:bg-canvas aria-selected:bg-accent-soft aria-selected:text-accent-ink">{{ $nombre }}</button>
                @endforeach
            </div>
            @if ($errors->any())
                <p role="alert" class="mx-4 mt-4 rounded-xl bg-(--notice-error-soft) p-3 text-sm text-(--notice-error)">{{ $errors->first() }}</p>
            @endif
            <div class="grid items-start gap-5 p-3 @md:p-5 @3xl:grid-cols-[minmax(18rem,0.9fr)_minmax(0,1.15fr)]">
                <div class="min-w-0">
                    <section role="tabpanel" id="panel-encabezado" aria-labelledby="tab-encabezado" x-show="tab === 'encabezado'">
                        @include('livewire.administracion.configuracion.diseno-encabezado')
                    </section>
                    <section role="tabpanel" id="panel-titulos" aria-labelledby="tab-titulos" x-cloak x-show="tab === 'titulos'">
                        @include('livewire.administracion.configuracion.diseno-titulos')
                    </section>
                    <section role="tabpanel" id="panel-pie" aria-labelledby="tab-pie" x-cloak x-show="tab === 'pie'">
                        @include('livewire.administracion.configuracion.diseno-pie')
                    </section>
                    @foreach ($resumen as $id => [$etiqueta, $valor])
                        <section x-cloak x-show="tab === '{{ $id }}'" role="tabpanel" id="panel-{{ $id }}" aria-labelledby="tab-{{ $id }}" tabindex="0"
                            class="rounded-xl border border-line p-4 text-sm">
                            <h2 class="font-semibold">{{ $etiqueta }}</h2>
                            <p class="mt-2 text-lg font-bold">{{ $valor }}</p>
                            @if ($id === 'pagina')
                                <p class="mt-2">Márgenes en mm (superior, derecho, inferior, izquierdo)</p>
                                <p>{{ implode(' · ', [$pagina['superior'], $pagina['derecho'], $pagina['inferior'], $pagina['izquierdo']]) }}</p>
                            @endif
                            <p class="mt-3 text-muted">Solo consulta. La edición de este apartado aún no está disponible.</p>
                        </section>
                    @endforeach
                </div>
                @include('livewire.administracion.configuracion.diseno-vista-previa')
            </div>
            <div class="flex flex-wrap items-center gap-2 border-t border-line p-4">
                <button type="button" class="secondary-button rounded-full" x-on:click="confirm('resetDesign')" :disabled="uploading">
                    <x-icon name="history" class="size-4" /> Restablecer
                </button>
                <span role="status" class="mr-auto text-xs font-semibold text-(--notice-warning)">
                    <span x-cloak x-show="pending">Cambios pendientes</span>
                </span>
                <button type="button" class="secondary-button rounded-full disabled:opacity-50" x-on:click="confirm('discard')" :disabled="!pending || uploading">Descartar cambios</button>
                <button type="submit" class="primary-button rounded-full disabled:opacity-50" :disabled="!canSave" wire:loading.attr="disabled">
                    <x-icon name="save" class="size-4" /> Guardar cambios
                </button>
            </div>
            <details class="border-t border-line px-4 text-sm text-muted">
                <summary class="cursor-pointer py-3 font-semibold">¿Dónde se aplica el encabezado?</summary>
                <p class="pb-4">Al guardar, el encabezado se actualizará en las próximas exportaciones de Inventario (Equipos tecnológicos, Herramientas, Insumos, Tinta y Recargas de tinta),
                    Movimientos (Entradas, Salidas, Préstamos y Devoluciones), Catálogos (Categorías, Tipos de equipo, Marcas, Departamentos y Unidades de medida)
                    e Historial de movimientos. En Reportes, se aplicará a Excel, PDF y la vista de impresión.
                    En Administración, se aplicará a las exportaciones de Usuarios y Auditoría del sistema.
                    Taller usa el encabezado general hasta que se guarde uno propio en Configuración del taller.</p>
            </details>
        </form>
    </div>
</div>
