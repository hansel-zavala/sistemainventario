@php($graficos = array_intersect_key($widgets, array_flip(['movimientos', 'prestamos'])))
<div role="status" @class(['grid gap-4', 'xl:col-span-2' => isset($widgets['disponibilidad']) || isset($widgets['taller']), 'xl:row-span-2' => count($graficos) === 2])>
    <span class="sr-only">Cargando gráficos históricos…</span>
    @foreach ($graficos as $grafico)
        <x-dashboard.esqueleto tipo="grafico" />
    @endforeach
</div>
