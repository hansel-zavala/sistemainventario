<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Models\User;

final class RegistroWidgets
{
    public const MAXIMO_ACTIVIDAD = 10;

    /**
     * @return array<string, array{nombre: string, descripcion: string, icono: string, componente: string,
     *     orden: int, ancho: string, fuentes: list<string>, habilitado: bool, visible: bool,
     *     personalizable: bool, obligatorio: bool, usa_periodo: bool, actual: bool, grupo: ?string}>
     */
    public function disponibles(User $usuario): array
    {
        return $this->para($usuario)['widgets'];
    }

    /**
     * Future integration point for the user's stored dashboard settings.
     * An empty set restores the server defaults.
     *
     * @return array{widgets: array, secciones: list<string>, historicos: array, actuales: array, periodo: string, grafico_movimientos: string, limite_actividad: int}
     */
    public function para(User $usuario): array
    {
        return $this->resolver($usuario, []);
    }

    /**
     * @param  array<string, mixed>  $preferencias
     * @return array{widgets: array, secciones: list<string>, historicos: array, actuales: array, periodo: string, grafico_movimientos: string, limite_actividad: int}
     */
    public function resolver(User $usuario, array $preferencias): array
    {
        abort_unless($usuario->can('dashboard.ver'), 403);

        $configuracion = config('dashboard');
        $widgets = $this->widgetsAutorizados($usuario, $configuracion, $preferencias);

        $secciones = $historicos = $actuales = [];
        foreach ($widgets as $clave => $widget) {
            $secciones[$widget['grupo'] ?? $clave] = true;
            if ($widget['grupo'] !== 'graficos') {
                continue;
            }

            $widget['posicion'] = count($historicos) + count($actuales) + 1;
            if ($widget['usa_periodo']) {
                $historicos[$clave] = $widget;
            } else {
                $actuales[$clave] = $widget;
            }
        }

        $periodo = array_filter(array_column($historicos, 'personalizable')) ? ($preferencias['periodo'] ?? null) : null;
        $grafico = ($widgets['movimientos']['personalizable'] ?? false) ? ($preferencias['grafico_movimientos'] ?? null) : null;
        $limite = ($widgets['actividad']['personalizable'] ?? false) ? ($preferencias['limite_actividad'] ?? null) : null;

        return [
            'widgets' => $widgets,
            'secciones' => array_keys($secciones),
            'historicos' => $historicos,
            'actuales' => $actuales,
            'periodo' => is_string($periodo) && isset(ActividadHistorica::PERIODOS[$periodo]) ? $periodo : $configuracion['periodo'],
            'grafico_movimientos' => in_array($grafico, ['barras', 'lineas'], true) ? $grafico : $configuracion['grafico_movimientos'],
            'limite_actividad' => is_int($limite) && $limite >= 1 && $limite <= self::MAXIMO_ACTIVIDAD ? $limite : $configuracion['limite_actividad'],
        ];
    }

    /**
     * @param  array<string, mixed>  $configuracion
     * @param  array<string, mixed>  $preferencias
     * @return array<string, array<string, mixed>>
     */
    private function widgetsAutorizados(User $usuario, array $configuracion, array $preferencias): array
    {
        $accesos = $preferencias['accesos'] ?? null;
        $autorizadas = [];
        $widgets = [];

        foreach ($configuracion['widgets'] as $clave => $definicion) {
            $widget = array_replace($configuracion['predeterminados'], $definicion);
            $opciones = $preferencias['widgets'][$clave] ?? [];
            if ($widget['personalizable'] && is_array($opciones)) {
                if (is_bool($opciones['visible'] ?? null)) {
                    $widget['visible'] = $opciones['visible'];
                }
                if (is_int($opciones['orden'] ?? null) && $opciones['orden'] >= 0) {
                    $widget['orden'] = $opciones['orden'];
                }
            }
            $widget['visible'] = $widget['obligatorio'] || $widget['visible'];
            if (! $widget['habilitado'] || ! $widget['visible']) {
                continue;
            }

            $fuentes = [];
            foreach ($widget['fuentes'] as $fuente) {
                $permisos = $configuracion['permisos'][$fuente] ?? [];
                $autorizadas[$fuente] ??= $permisos !== [] && $usuario->can($permisos);
                if ($autorizadas[$fuente]) {
                    $fuentes[] = $fuente;
                }
            }

            if ($clave === 'accesos' && $widget['personalizable'] && is_array($accesos) && array_is_list($accesos)) {
                $seleccion = array_filter($accesos, static fn (mixed $accion): bool => in_array($accion, $fuentes, true));
                if ($seleccion !== []) {
                    $fuentes = array_values(array_unique($seleccion));
                }
            }

            if ($fuentes !== []) {
                $widget['fuentes'] = $fuentes;
                $widgets[$clave] = $widget;
            }
        }

        uasort($widgets, static fn (array $a, array $b): int => $a['orden'] <=> $b['orden']);

        return $widgets;
    }
}
