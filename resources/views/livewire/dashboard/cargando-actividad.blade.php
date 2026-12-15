<div role="status" @class(['grid gap-4', 'xl:col-span-2' => $conActuales, 'xl:row-span-2' => count($graficos) === 2])>
    <x-dashboard.encabezado id="actividad-sistema" titulo="Actividad del sistema"
        descripcion="Resumen de las operaciones realizadas." icono="chart-column">
        <span>Cargando gráficos históricos…</span>
    </x-dashboard.encabezado>
    @foreach ($graficos as $grafico)
        <x-dashboard.esqueleto tipo="grafico" />
    @endforeach
</div>
