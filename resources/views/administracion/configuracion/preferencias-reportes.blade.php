@php($personal = $personal ?? false)

<x-layouts.app title="Preferencias de reportes">
    <div class="appearance-settings flex w-full flex-col gap-4 text-ink sm:gap-6">
        <x-page-header title="Preferencias de reportes" :section="$personal ? 'Reportes' : 'Configuración'"
            icon="chart-column" description="Configura el formato de exportación y la vista del historial de reportes." />

        <div @class(['appearance-columns' => ! $personal])>
            @unless ($personal)
                <x-administracion.configuracion-nav actual="preferencias-reportes" />
            @endunless

            <livewire:reportes.preferencias />
        </div>
    </div>
</x-layouts.app>
