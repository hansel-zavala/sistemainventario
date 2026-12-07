<?php

namespace App\Services;

use App\Models\ServicioTaller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

class ServiciosTallerTable
{
    public const COLUMNS = [
        'folio' => 'N.º de hoja', 'departamento' => 'Departamento', 'usuario' => 'Usuario',
        'entrega' => 'Entrega', 'tecnico' => 'Técnico asignado',
    ];

    public const FILTER_MESSAGES = [
        'hasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
        'desde.date_format' => 'Ingrese una fecha inicial válida.',
        'hasta.date_format' => 'Ingrese una fecha final válida.',
    ];

    /** @param array<string, mixed> $filters
     * @return array<string, array>
     */
    public static function filterRules(array $filters): array
    {
        return [
            'departamento' => ['nullable', 'string', 'max:255'],
            'tecnico' => ['nullable', 'string', 'max:255'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', ...(! empty($filters['desde']) ? ['after_or_equal:desde'] : [])],
        ];
    }

    /** @param array<string, mixed> $filters
     * @return Builder<ServicioTaller>
     */
    public function query(array $filters): Builder
    {
        $query = ServicioTaller::query();
        $search = mb_substr(trim($filters['buscar'] ?? ''), 0, 200);
        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(fn (Builder $hojas) => $hojas->whereLike('departamento', $term)
                ->orWhereLike('usuario', $term)->orWhereLike('numero_inventario', $term)
                ->orWhereRelation('ingreso', 'folio', 'like', $term)
                ->when(ctype_digit($search), fn (Builder $hojas) => $hojas->orWhere('id', ltrim($search, '0') ?: '0')));
        }

        foreach (['departamento' => 'departamento', 'tecnico' => 'tecnico_asignado'] as $filter => $column) {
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
            'folio' => 'id',
            'departamento' => 'departamento',
            'usuario' => 'usuario',
            'entrega' => 'entrega_en',
            'tecnico' => 'tecnico_asignado',
            default => null,
        };
        $direction = $filters['sortDirection'] ?? '';
        if ($column !== null && in_array($direction, ['asc', 'desc'], true)) {
            $query->orderBy($column, $direction);
        }
        $query->orderByDesc('id');

        return $query;
    }

    /** @return array{folio: string, departamento: string, usuario: string, entrega: string, tecnico: string} */
    public static function values(ServicioTaller $servicio): array
    {
        return [
            'folio' => $servicio->folio(), 'departamento' => $servicio->departamento,
            'usuario' => $servicio->usuario, 'entrega' => $servicio->entrega_en->format('d/m/Y H:i'),
            'tecnico' => $servicio->tecnico_asignado,
        ];
    }

    /** @param array<string, mixed> $filters
     * @param  list<string>  $columns
     * @return LazyCollection<int, list<string>>
     */
    public function exportRows(array $filters, array $columns): LazyCollection
    {
        return $this->query($filters)->lazy(500)->map(function (ServicioTaller $servicio) use ($columns): array {
            $values = self::values($servicio);

            return array_map(fn (string $column): string => $values[$column], $columns);
        });
    }
}
