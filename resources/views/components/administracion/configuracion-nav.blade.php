@props(['personal' => false, 'actual' => 'apariencia'])

@php
    $administracion = auth()->user()->puedeAdministrarSistema();
    $opciones = [];
    if ($personal || $administracion) {
        $opciones['apariencia'] = ['Apariencia', 'palette', $actual === 'apariencia' ? '#apariencia' : route('administracion.configuracion')];
    }
    if (! $personal && auth()->user()->can(\App\Services\Compartido\EncabezadoExportacion::PERMISO)) {
        $opciones['encabezado-exportacion'] = ['Encabezado de exportación', 'settings', route('administracion.configuracion.encabezado-exportacion')];
    }
    if (! $personal && auth()->user()->can(\App\Services\Taller\ConfiguracionTaller::PERMISO)) {
        $opciones['taller'] = ['Taller', 'tools', route('administracion.configuracion.taller')];
    }
    if (! $personal && $administracion && auth()->user()->can('reportes.ver')) {
        $opciones['preferencias-reportes'] = ['Preferencias de reportes', 'chart-column', route('administracion.configuracion.preferencias-reportes')];
    }
    if (! $personal && auth()->user()->puedeGestionarPermisosIndividuales()) {
        $opciones['individuales'] = ['Permisos individuales', 'key', route('administracion.configuracion.individuales')];
    }
    if (! $personal && auth()->user()->esSuperadministradorActivo()) {
        $opciones['roles'] = ['Roles y permisos', 'shield', route('administracion.configuracion.roles')];
        $opciones['respaldos'] = ['Respaldos', 'database', route('administracion.configuracion.respaldos')];
    }
@endphp

<nav aria-label="Secciones de configuración" class="space-y-1 rounded-2xl border border-line bg-surface p-2.5">
    @foreach ($opciones as $id => [$texto, $icono, $enlace])
        <a href="{{ $enlace }}" @if ($actual === $id) aria-current="page" @endif
            @class(['flex min-h-11 items-center gap-2.5 rounded-xl px-3 text-sm font-semibold motion-safe:transition-colors',
                'appearance-section-link' => $actual === $id, 'hover:bg-accent-soft hover:text-accent-ink' => $actual !== $id])>
            <x-icon :name="$icono" class="size-4 shrink-0" />
            <span class="flex-1">{{ $texto }}</span>
            <x-icon name="chevron" class="size-4 shrink-0" />
        </a>
    @endforeach
</nav>
