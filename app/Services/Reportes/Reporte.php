<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

abstract readonly class Reporte
{
    /**
     * @param  non-empty-list<string>  $permisosOrigen
     * @param  array<string, string>  $columnas
     * @param  list<string>  $palabrasClave
     * @param  list<string>  $formatos
     */
    public function __construct(
        public string $clave,
        public string $nombre,
        public string $descripcion,
        public string $categoria,
        public string $icono,
        public array $permisosOrigen,
        public array $columnas,
        public array $palabrasClave = [],
        public array $formatos = [],
        public bool $historico = false,
    ) {}

    /**
     * @param  array<string, string>  $seleccion
     * @return array<string, array{etiqueta: string, opciones: array<int|string, string>}>
     */
    abstract public function filtros(array $seleccion): array;

    /**
     * @param  array<string, string>  $filtros
     * @return LengthAwarePaginator<int, array<string, string|int|float|null>>
     */
    abstract public function vistaPrevia(array $filtros): LengthAwarePaginator;
}
