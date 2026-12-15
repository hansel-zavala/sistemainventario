@props(['fuentes', 'datos', 'puedeVerBajas'])

<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    @foreach ($fuentes as $tipo)
        @php
            $resumen = $datos[$tipo];
            $singular = ($resumen['total'] ?? 0) === 1;
            [$titulo, $icono, $unidad] = match ($tipo) {
                'equipos' => ['Equipos tecnológicos', 'monitor', $singular ? 'activo' : 'activos'],
                'herramientas' => ['Herramientas', 'tools', $singular ? 'registro activo' : 'registros activos'],
                'insumos' => ['Insumos', 'inventory', $singular ? 'tipo activo' : 'tipos activos'],
                'tintas' => ['Inventario de tinta', 'drop', $singular ? 'referencia activa' : 'referencias activas'],
            };
        @endphp
        <x-dashboard.indicador :titulo="$titulo" :icono="$icono" :unidad="$unidad"
            :valor="$resumen['total'] ?? null" :url="$puedeVerBajas ? route('reportes.generar', ['tipo' => 'inventario.'.$tipo, 'panel' => 'activos']) : route('inventario.'.$tipo)">
            @if ($resumen && $tipo === 'equipos')
                <p><span class="font-medium text-green-700">{{ $resumen['disponibles'] }} {{ $resumen['disponibles'] === 1 ? 'disponible' : 'disponibles' }}</span> · {{ $resumen['prestados'] }} en préstamo</p>
                <p>{{ $resumen['reservados'] }} en reserva</p>
            @elseif ($resumen && $tipo === 'herramientas')
                <p>{{ $resumen['individuales'] }} de control individual · {{ $resumen['total'] - $resumen['individuales'] }} por cantidad</p>
                <p>{{ $resumen['disponibles'] }} con disponibilidad · {{ $resumen['prestadas'] }} con préstamos</p>
            @elseif ($resumen)
                <p>{{ $resumen['total_bajas'] - $resumen['agotadas'] }} con existencias bajas</p>
                <p @class(['font-medium text-red-700' => $resumen['agotadas'] > 0])>{{ $resumen['agotadas'] }} sin existencias</p>
            @endif
        </x-dashboard.indicador>
    @endforeach
</div>
