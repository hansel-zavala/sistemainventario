@props(['seccion', 'titulo', 'descripcion', 'icono'])

<div x-data x-on:beforeunload.window="if (Object.keys($wire.cambios).length) { $event.preventDefault(); $event.returnValue = true }"
    class="appearance-settings flex w-full flex-col gap-4 text-ink sm:gap-6">
    <x-page-header :title="$titulo" section="Configuración" :icon="$icono" :description="$descripcion">
        <x-slot:actions>
            <span class="inline-flex items-center gap-2 rounded-full border border-line bg-surface px-3 py-1.5 text-sm font-semibold">
                {{ $indicador }}
            </span>
        </x-slot:actions>
    </x-page-header>

    <div class="grid items-start gap-4 @3xl:grid-cols-[17rem_minmax(0,1fr)]">
        <aside class="min-w-0 space-y-4">
            <x-administracion.configuracion-nav :actual="$seccion" />
            <section class="space-y-3 rounded-2xl border border-line bg-surface p-3">
                {{ $lista }}
            </section>
        </aside>
        <section class="@container min-w-0 space-y-4" aria-label="Editor de permisos">
            {{ $slot }}
        </section>
    </div>
</div>
