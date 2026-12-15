<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Models\User;

final class RegistroWidgets
{
    /**
     * @return array<string, array{nombre: string, descripcion: string, icono: string, componente: string,
     *     orden: int, ancho: string, fuentes: list<string>, habilitado: bool, visible: bool,
     *     personalizable: bool, obligatorio: bool, usa_periodo: bool, actual: bool}>
     */
    public function disponibles(User $usuario): array
    {
        abort_unless($usuario->can('dashboard.ver'), 403);

        $configuracion = config('dashboard');
        $autorizadas = [];
        $widgets = [];

        foreach ($configuracion['widgets'] as $clave => $definicion) {
            $widget = array_replace($configuracion['predeterminados'], $definicion);
            if (! $widget['habilitado'] || (! $widget['visible'] && ! $widget['obligatorio'])) {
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

            if ($fuentes !== []) {
                $widget['fuentes'] = $fuentes;
                $widgets[$clave] = $widget;
            }
        }

        uasort($widgets, static fn (array $a, array $b): int => $a['orden'] <=> $b['orden']);

        return $widgets;
    }
}
