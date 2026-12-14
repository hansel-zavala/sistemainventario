<?php

declare(strict_types=1);

namespace App\Services\Reportes;

interface ReporteExportable
{
    /**
     * @param  array<string, string>  $filtros
     * @return iterable<array<string, string|int|float|null>>
     */
    public function filas(array $filtros): iterable;

    /** @param array<string, string> $filtros */
    public function periodo(array $filtros): string;
}
