<?php

namespace App\Services\Inventario;

final class CantidadInventario
{
    public const MAXIMO = 999999999999;

    /** Convierte valores ya validados con la escala de DECIMAL(12, 2). */
    public static function centesimas(string|int|float $cantidad): int
    {
        return (int) round((float) $cantidad * 100);
    }

    public static function decimal(int $centesimas): string
    {
        return sprintf('%d.%02d', intdiv($centesimas, 100), $centesimas % 100);
    }
}
