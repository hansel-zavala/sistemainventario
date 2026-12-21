@php
    $navigation = [
        ['label' => 'Inventario', 'icon' => 'inventory', 'items' => [
            ['inventario.equipos', 'Equipos tecnológicos', 'monitor', 'permiso' => 'inventario.equipos.ver'],
            ['inventario.herramientas', 'Herramientas', 'tools', 'permiso' => 'inventario.herramientas.ver'],
            ['inventario.insumos', 'Insumos', 'box', 'permiso' => 'inventario.insumos.ver'],
            ['inventario.tintas', 'Tinta', 'drop', 'permiso' => 'inventario.tintas.ver'],
            ['inventario.tintas.recargas', 'Recargas de tinta', 'refill', 'permiso' => 'inventario.recargas.ver'],
        ]],
        ['label' => 'Movimientos', 'icon' => 'movements', 'items' => [
            ['movimientos.entradas', 'Entradas', 'entry', 'permiso' => 'movimientos.entradas.ver'],
            ['movimientos.salidas', 'Salidas', 'exit', 'permiso' => 'movimientos.salidas.ver'],
            ['movimientos.prestamos', 'Préstamos', 'loan', 'permiso' => 'movimientos.prestamos.ver'],
            ['movimientos.devoluciones', 'Devoluciones', 'return', 'permiso' => 'movimientos.devoluciones.ver'],
        ]],
        ['label' => 'Catálogos', 'icon' => 'catalog', 'items' => [
            ['catalogos.categorias', 'Categorías', 'tag', 'permiso' => 'catalogos.categorias.ver'],
            ['catalogos.tipos-equipo', 'Tipos de equipo', 'devices', 'permiso' => 'catalogos.tipos-equipo.ver'],
            ['catalogos.marcas', 'Marcas', 'brand', 'permiso' => 'catalogos.marcas.ver'],
            ['catalogos.departamentos', 'Departamentos', 'building', 'permiso' => 'catalogos.departamentos.ver'],
            ['catalogos.unidades-medida', 'Unidades de medida', 'ruler', 'permiso' => 'catalogos.unidades-medida.ver'],
        ]],
        ['label' => 'Historial', 'icon' => 'history', 'items' => [
            ['historial.movimientos', 'Historial de movimientos', 'history', 'permiso' => 'historial.movimientos.ver'],
        ]],
    ];

    if (auth()->user()->can('acceder-taller')) {
        $navigation[] = ['label' => 'Taller', 'icon' => 'tools', 'items' => [
            ['taller.atencion.index', 'Atención de Taller', 'tools', 'taller.atencion.*', 'permiso' => 'taller.ingresos.ver'],
            ['taller.ingresos.index', 'Ingresos', 'entry', 'taller.ingresos.*', 'permiso' => 'taller.ingresos.ver'],
            ['taller.servicio.index', 'Servicio', 'audit', 'taller.servicio.*', 'permiso' => 'taller.servicio.ver'],
            ['taller.diagnostico.index', 'Diagnóstico', 'search', 'taller.diagnostico.*', 'permiso' => 'taller.diagnostico.ver'],
            ['taller.salidas.index', 'Pases de salida', 'exit', 'taller.salidas.*', 'permiso' => 'taller.pases.ver'],
        ]];
    }

    $navigation[] = ['label' => 'Seguimiento y control', 'icon' => 'chart-column', 'direct' => true, 'items' => [
        ['reportes.index', 'Reportes', 'chart-column', 'reportes.*', 'permiso' => 'reportes.ver'],
    ]];

    if (auth()->user()->puedeAdministrarSistema()) {
        $navigation[] = ['label' => 'Administración', 'icon' => 'shield', 'items' => [
            ['administracion.usuarios', 'Usuarios', 'users', 'permiso' => 'usuarios.ver'],
            ['administracion.auditorias', 'Auditoría del sistema', 'audit', 'permiso' => 'auditoria.ver'],
            ['administracion.configuracion', 'Configuración', 'settings', 'administracion.configuracion*'],
        ]];
    } elseif (auth()->user()->canAny([\App\Services\Compartido\EncabezadoExportacion::PERMISO, \App\Services\Taller\ConfiguracionTaller::PERMISO])) {
        $rutaConfiguracion = auth()->user()->can(\App\Services\Compartido\EncabezadoExportacion::PERMISO)
            ? 'administracion.configuracion.encabezado-exportacion'
            : 'administracion.configuracion.taller';
        $navigation[] = ['label' => 'Administración', 'icon' => 'shield', 'items' => [
            [$rutaConfiguracion, 'Configuración', 'settings', 'administracion.configuracion*'],
        ]];
    }

    foreach ($navigation as $index => $grupo) {
        $items = array_filter($grupo['items'], fn (array $item): bool => ! isset($item['permiso']) || auth()->user()->can($item['permiso']));
        if ($items === []) {
            unset($navigation[$index]);
        } else {
            $navigation[$index]['items'] = $items;
        }
    }

    $currentSection = request()->routeIs('perfil.apariencia') ? 'Mi perfil' : null;
    $currentPage = $title ?? 'Dashboard';
    foreach ($navigation as $group) {
        foreach ($group['items'] as $item) {
            [$route, $label] = $item;
            if (request()->routeIs($item[3] ?? $route)) {
                $currentSection = $group['label'];
                $currentPage = $label;
            }
        }
    }
@endphp
<!DOCTYPE html>
<html lang="es" data-appearance-user="{{ auth()->id() }}" data-theme="light" data-palette="{{ config('appearance.defaults.palette') }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? $currentPage }} | Sistema de Inventario</title>
    <link rel="icon" href="{{ asset('image/LogoLaCeibaPNG.webp') }}">
    @include('components.layouts.appearance')
    <script>
        try {
            document.documentElement.dataset.sidebarCompact = localStorage.getItem('inventory.sidebar.{{ auth()->id() }}.compact') === 'true' ? 'true' : 'false';
        } catch {}
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="app-shell min-h-dvh bg-canvas text-ink antialiased">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[100] focus:rounded-lg focus:bg-surface focus:p-3 focus:text-accent-ink">Saltar al contenido</a>
    <div data-app-navigation data-user-id="{{ auth()->id() }}">
        <button type="button" data-sidebar-backdrop hidden tabindex="-1" aria-label="Cerrar menú" class="fixed inset-0 z-40 bg-overlay lg:hidden"></button>
        <x-layouts.sidebar :navigation="$navigation" />
        <div data-page-content class="app-content min-w-0">
            <x-layouts.topbar :current-section="$currentSection" :current-page="$currentPage" />
            <main id="main-content" tabindex="-1" class="min-w-0 p-4 outline-none sm:p-6 lg:p-8">
                {{ $slot }}
            </main>
        </div>
        <div data-navigation-tooltip hidden role="tooltip" class="pointer-events-none fixed z-[70] max-w-64 rounded-lg bg-ink px-3 py-2 text-xs font-medium text-surface shadow-lg"></div>
    </div>
    <x-confirmation-dialog />
    @persist('toasts-'.auth()->id())
        <x-toast-stack />
    @endpersist
    @if ($aviso = session()->pull('toast'))
        <div hidden x-data x-init="$nextTick(() => $dispatch('toast', @js($aviso)))"></div>
    @endif
    @livewireScripts
</body>
</html>
