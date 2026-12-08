<?php

namespace App\Services;

use App\Models\ServicioTaller;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\Rule;
use stdClass;

class ServiciosTallerTable
{
    public const COLUMNS = [
        'folio' => 'N.º de hoja', 'departamento' => 'Departamento', 'usuario' => 'Usuario',
        'entrega' => 'Entrega', 'tecnico' => 'Técnico asignado', 'estado' => 'Estado del servicio',
    ];

    public const ESTADOS = [
        'pendiente' => 'Pendiente de servicio',
        'completado' => 'Completado',
    ];

    public const FILTER_MESSAGES = [
        'hasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
        'desde.date_format' => 'Ingrese una fecha inicial válida.',
        'hasta.date_format' => 'Ingrese una fecha final válida.',
        'estado.in' => 'Seleccione un estado de servicio válido.',
    ];

    /** @param array<string, mixed> $filters
     * @return array<string, array>
     */
    public static function filterRules(array $filters): array
    {
        return [
            'departamento' => ['nullable', 'string', 'max:255'],
            'tecnico' => ['nullable', 'string', 'max:255'],
            'estado' => ['nullable', Rule::in(array_keys(self::ESTADOS))],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', ...(! empty($filters['desde']) ? ['after_or_equal:desde'] : [])],
        ];
    }

    /** @param array<string, mixed> $filters */
    public function query(array $filters): Builder
    {
        $query = $this->registros();
        $search = mb_substr(trim($filters['buscar'] ?? ''), 0, 200);
        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(fn (Builder $hojas) => $hojas->whereLike('departamento', $term)
                ->orWhereLike('usuario', $term)->orWhereLike('numero_inventario', $term)
                ->orWhereLike('folio_ingreso', $term)
                ->when(ctype_digit($search), fn (Builder $hojas) => $hojas->orWhere('servicio_id', ltrim($search, '0') ?: '0')));
        }

        foreach (['departamento' => 'departamento', 'tecnico' => 'tecnico_asignado', 'estado' => 'estado'] as $filter => $column) {
            if (filled($filters[$filter] ?? null)) {
                $query->where($column, $filters[$filter]);
            }
        }
        if (filled($filters['desde'] ?? null)) {
            $query->whereDate('entrega_en', '>=', $filters['desde']);
        }
        if (filled($filters['hasta'] ?? null)) {
            $query->whereDate('entrega_en', '<=', $filters['hasta']);
        }

        $column = match ($filters['sortColumn'] ?? '') {
            'folio' => 'servicio_id',
            'departamento' => 'departamento',
            'usuario' => 'usuario',
            'entrega' => 'entrega_en',
            'tecnico' => 'tecnico_asignado',
            'estado' => 'estado',
            default => null,
        };
        $direction = $filters['sortDirection'] ?? '';
        if ($column !== null && in_array($direction, ['asc', 'desc'], true)) {
            $query->orderBy($column, $direction);
        }
        $query->orderByDesc('fecha_registro')->orderByDesc('servicio_id')->orderByDesc('ingreso_id');

        return $query;
    }

    /** @return array<string, array<array-key, string>> */
    public function opcionesFiltros(): array
    {
        $registros = $this->registros();
        $opciones = ['estado' => self::ESTADOS];
        foreach (['departamento' => 'departamento', 'tecnico' => 'tecnico_asignado'] as $filtro => $columna) {
            $opciones[$filtro] = (clone $registros)->whereNotNull($columna)
                ->where($columna, '<>', '')->distinct()->orderBy($columna)->pluck($columna, $columna)->all();
        }

        return $opciones;
    }

    /** @return array{folio: string, departamento: string, usuario: string, entrega: string, tecnico: string, estado: string} */
    public static function values(stdClass $servicio): array
    {
        return [
            'folio' => $servicio->servicio_id === null ? 'Ingreso '.$servicio->folio_ingreso : ServicioTaller::formatearFolio((int) $servicio->servicio_id),
            'departamento' => $servicio->departamento ?? '',
            'usuario' => $servicio->usuario ?? '',
            'entrega' => $servicio->entrega_en === null ? '' : Carbon::parse($servicio->entrega_en)->format('d/m/Y H:i'),
            'tecnico' => $servicio->tecnico_asignado ?? '',
            'estado' => self::ESTADOS[$servicio->estado],
        ];
    }

    /** @param array<string, mixed> $filters
     * @param  list<string>  $columns
     * @return LazyCollection<int, list<string>>
     */
    public function exportRows(array $filters, array $columns): LazyCollection
    {
        return $this->query($filters)->lazy(500)->map(function (stdClass $servicio) use ($columns): array {
            $values = self::values($servicio);

            return array_map(fn (string $column): string => $values[$column], $columns);
        });
    }

    private function registros(): Builder
    {
        $hojas = DB::table('servicios_taller as hoja')
            ->leftJoin('ingresos_taller as ingreso', 'ingreso.id', '=', 'hoja.ingreso_id')
            ->select(
                'hoja.id as servicio_id', 'hoja.ingreso_id', 'ingreso.folio as folio_ingreso',
                'hoja.departamento', 'hoja.usuario', 'hoja.entrega_en', 'hoja.tecnico_asignado',
                'hoja.numero_inventario', 'hoja.created_at as fecha_registro',
            )->selectRaw('? as estado', ['completado']);

        $pendientes = DB::table('ingresos_taller as ingreso')
            ->whereNotNull('ingreso.folio')
            ->whereNotExists(fn (Builder $query) => $query->from('servicios_taller')->whereColumn('ingreso_id', 'ingreso.id'))
            ->selectRaw('null as servicio_id')
            ->addSelect('ingreso.id as ingreso_id', 'ingreso.folio as folio_ingreso', 'ingreso.departamento_nombre as departamento', 'ingreso.entregado_por as usuario')
            ->selectRaw('null as entrega_en')
            ->addSelect('ingreso.tecnico_nombre as tecnico_asignado', 'ingreso.numero_inventario', 'ingreso.fecha_ingreso as fecha_registro')
            ->selectRaw('? as estado', ['pendiente']);

        return DB::query()->fromSub($hojas->unionAll($pendientes), 'seguimiento');
    }
}
