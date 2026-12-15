<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use App\Services\MovimientosTable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

abstract readonly class Reporte
{
    /**
     * @param  non-empty-list<string>  $permisosOrigen
     * @param  array<string, string>  $columnas
     * @param  list<string>  $palabrasClave
     * @param  list<string>  $formatos
     * @param  array<string, list<string>>  $dependencias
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
        public array $dependencias = [],
    ) {}

    /**
     * @param  array<string, string>  $seleccion
     * @return array<string, array{etiqueta: string, opciones: array<int|string, string>}>
     */
    abstract public function filtros(array $seleccion): array;

    /**
     * @param  array<string, array{etiqueta: string, opciones: array<int|string, string>}>  $campos
     * @return array<string, array>
     */
    public function reglas(array $campos, ?string $desde = null): array
    {
        $reglas = ['filtros' => $campos === [] ? ['array', 'max:0'] : ['array:'.implode(',', array_keys($campos))]];
        foreach ($campos as $clave => $campo) {
            $reglas['filtros.'.$clave] = ['nullable', 'string', Rule::in(array_keys($campo['opciones']))];
        }

        if ($this->historico) {
            $fechas = MovimientosTable::filterRules(['desde' => $desde]);
            $reglas['desde'] = $fechas['desde'];
            $reglas['hasta'] = $fechas['hasta'];
        }

        return $reglas;
    }

    /**
     * @param  array<string, string>  $filtros
     * @return array<string, int>
     */
    public function totales(array $filtros): array
    {
        return [];
    }

    /**
     * @param  array<string, string>  $filtros
     * @return list<string>
     */
    public function formatosPara(array $filtros): array
    {
        return $this->formatos;
    }

    /**
     * @param  array<string, string>  $filtros
     * @return LengthAwarePaginator<int, array<string, string|int|float|null>>
     */
    abstract public function vistaPrevia(array $filtros): LengthAwarePaginator;
}
