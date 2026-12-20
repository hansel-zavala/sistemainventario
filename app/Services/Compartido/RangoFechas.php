<?php

namespace App\Services\Compartido;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

final class RangoFechas
{
    /** @param array<string, mixed> $filtros */
    public static function aplicar(Builder|EloquentBuilder $consulta, string $columna, array $filtros): void
    {
        foreach (['desde', 'hasta'] as $campo) {
            $fecha = $filtros[$campo] ?? '';
            if ($fecha === '') {
                continue;
            }

            if (! is_string($fecha) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $fecha, $partes)
                || ! checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1])) {
                $consulta->whereRaw('1 = 0');

                return;
            }

            if ($campo === 'desde') {
                $consulta->where($columna, '>=', $fecha);
            } elseif ($fecha === '9999-12-31') {
                $consulta->whereNotNull($columna);
            } else {
                // El límite exclusivo conserva las fracciones de segundo del último día.
                $consulta->where($columna, '<', CarbonImmutable::parse($fecha)->addDay()->toDateString());
            }
        }
    }
}
