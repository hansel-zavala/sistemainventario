<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use App\Models\User;
use App\Services\Movimientos\MovimientosTable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

abstract readonly class Reporte
{
    /**
     * @param  array<string, array{0: string, ...}>  $definiciones
     * @return array<string, string>
     */
    protected static function titulosPorClave(array $definiciones, string $prefijo = ''): array
    {
        $titulos = [];
        foreach ($definiciones as $clave => [$nombre]) {
            $titulos[$prefijo.$clave] = $nombre;
        }

        return $titulos;
    }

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

    /** @param array<string,string> $filtros */
    public function periodo(array $filtros): string
    {
        if (! $this->historico) {
            return 'Estado actual';
        }
        if (! isset($filtros['desde']) && ! isset($filtros['hasta'])) {
            return 'Todo el historial';
        }

        $fecha = static fn (string $valor): string => Carbon::parse($valor)->format('d/m/Y');

        return (isset($filtros['desde']) ? $fecha($filtros['desde']) : 'Sin inicio').' — '.(isset($filtros['hasta']) ? $fecha($filtros['hasta']) : 'Sin límite');
    }

    /**
     * @param  non-empty-list<string>  $origenes
     * @return list<string>
     */
    protected static function formatosAutorizados(User $usuario, array $origenes): array
    {
        foreach ($origenes as $origen) {
            if (! $usuario->can($origen.'.exportar')) {
                return [];
            }
        }

        return array_values(array_filter(['pdf', 'excel'], static fn (string $formato): bool => $usuario->can('reportes.'.$formato)));
    }
}
