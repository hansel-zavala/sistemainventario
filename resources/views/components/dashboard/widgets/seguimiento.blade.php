@props(['fuentes', 'datos', 'puedeVerBajas'])

<div class="grid grid-cols-1 gap-4 md:grid-cols-3">
    @if (in_array('prestamos', $fuentes, true))
        <x-dashboard.indicador titulo="Préstamos activos" icono="loan" tono="prestamo"
            :valor="$datos['prestamos']['total'] ?? null" :url="route('movimientos.prestamos', ['filtroEstado' => 'activo'])">
            @if ($datos['prestamos'])
                <p>{{ $datos['prestamos']['parciales'] }} con devolución parcial ·
                    <span @class(['font-medium text-red-700' => $datos['prestamos']['vencidos'] > 0])>{{ $datos['prestamos']['vencidos'] }} {{ $datos['prestamos']['vencidos'] === 1 ? 'vencido' : 'vencidos' }}</span>
                </p>
            @endif
        </x-dashboard.indicador>
    @endif
    @if (array_key_exists('bajas', $datos))
        <x-dashboard.indicador titulo="Existencias bajas" icono="alert-triangle" tono="alerta"
            :unidad="($datos['bajas']['total'] ?? 0) === 1 ? 'referencia' : 'referencias'"
            :valor="$datos['bajas']['total'] ?? null" :url="$puedeVerBajas ? route('reportes.generar', ['tipo' => 'inventario.existencias-bajas', 'panel' => 'bajas']) : null">
            @if ($datos['bajas'])
                <p>{{ $datos['bajas']['total'] - $datos['bajas']['agotadas'] }} con saldo bajo ·
                    <span @class(['font-medium text-red-700' => $datos['bajas']['agotadas'] > 0])>{{ $datos['bajas']['agotadas'] }} sin existencias</span>
                </p>
            @endif
        </x-dashboard.indicador>
    @endif
    @if (in_array('taller', $fuentes, true))
        <x-dashboard.indicador titulo="Atenciones técnicas pendientes" icono="tools"
            :unidad="($datos['taller']['total'] ?? 0) === 1 ? 'ingreso' : 'ingresos'"
            :valor="$datos['taller']['total'] ?? null" :url="route('taller.atencion.index', ['estadoAtencion' => 'emitidos_sin_pase'])">
            @if ($datos['taller'])
                <p>{{ $datos['taller']['sin_iniciar'] }} sin iniciar · {{ $datos['taller']['total'] - $datos['taller']['sin_iniciar'] }} con atención incompleta</p>
            @endif
        </x-dashboard.indicador>
    @endif
</div>

@if (in_array('prestamos', $fuentes, true) && auth()->user()->can(['reportes.ver', 'reportes.movimientos']))
    <div class="flex flex-wrap gap-x-5 text-sm font-semibold text-accent-ink">
        <a class="inline-flex min-h-11 items-center hover:underline" href="{{ route('reportes.generar', ['tipo' => 'movimientos.prestamos', 'panel' => 'activos']) }}">Reporte de préstamos activos</a>
        @if ($datos['prestamos']['parciales'] ?? 0)
            <a class="inline-flex min-h-11 items-center hover:underline" href="{{ route('reportes.generar', ['tipo' => 'movimientos.prestamos', 'panel' => 'parciales']) }}">Ver préstamos con devolución parcial</a>
        @endif
    </div>
@endif
