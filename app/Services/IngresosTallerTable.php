<?php

namespace App\Services;

use App\Models\IngresoTaller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\Rule;

class IngresosTallerTable
{
    public const COLUMNS = [
        'folio' => 'Folio',
        'tipo_equipo' => 'Tipo de equipo',
        'departamento_nombre' => 'Departamento',
        'fecha_ingreso' => 'Fecha de ingreso',
        'estado' => 'Estado',
    ];

    public const FILTER_MESSAGES = [
        'hasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
        'desde.date_format' => 'Ingrese una fecha inicial válida.',
        'hasta.date_format' => 'Ingrese una fecha final válida.',
        'departamentoId.exists' => 'Seleccione un departamento válido.',
        'departamentoId.integer' => 'Seleccione un departamento válido.',
        'filtroEstado.in' => 'Seleccione un estado válido.',
    ];

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, array>
     */
    public static function filterRules(array $filters): array
    {
        return [
            'tipoEquipo' => ['nullable', 'string', 'max:100'],
            'departamentoId' => ['nullable', 'bail', 'integer', 'exists:departamentos,id'],
            'filtroEstado' => ['nullable', Rule::in(array_keys(IngresoTaller::ESTADOS_INGRESO))],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', ...(! empty($filters['desde']) ? ['after_or_equal:desde'] : [])],
        ];
    }

    /** @param array<string, mixed> $filters
     * @return Builder<IngresoTaller>
     */
    public function query(array $filters): Builder
    {
        $search = mb_substr(trim($filters['buscar'] ?? ''), 0, 100);
        $query = IngresoTaller::query()->select([
            'id', 'folio', 'tipo_equipo', 'marca', 'numero_inventario', 'departamento_nombre', 'fecha_ingreso', 'firmado_en',
        ]);

        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(fn (Builder $ingresos) => $ingresos->whereLike('folio', $term)
                ->orWhereLike('numero_inventario', $term)
                ->orWhereRelation('equipoTaller.equipo', fn (Builder $equipment) => $equipment->whereLike('numero_inventario', $term)));
        }

        foreach (['tipoEquipo' => 'tipo_equipo', 'departamentoId' => 'departamento_id'] as $filter => $column) {
            if (filled($filters[$filter] ?? null)) {
                $query->where($column, $filters[$filter]);
            }
        }

        match ($filters['filtroEstado'] ?? null) {
            'borrador' => $query->whereNull('folio')->whereNull('firmado_en'),
            'pendiente' => $query->whereNotNull('folio')->whereNull('firmado_en'),
            'firmado' => $query->whereNotNull('firmado_en'),
            default => null,
        };

        if (filled($filters['desde'] ?? null)) {
            $query->whereDate('fecha_ingreso', '>=', $filters['desde']);
        }
        if (filled($filters['hasta'] ?? null)) {
            $query->whereDate('fecha_ingreso', '<=', $filters['hasta']);
        }

        $column = $filters['sortColumn'] ?? '';
        $direction = $filters['sortDirection'] ?? '';
        if (isset(self::COLUMNS[$column]) && in_array($direction, ['asc', 'desc'], true)) {
            if ($column === 'estado') {
                $query->selectRaw('CASE WHEN firmado_en IS NOT NULL THEN 1 WHEN folio IS NOT NULL THEN 2 ELSE 0 END as estado_orden')
                    ->orderBy('estado_orden', $direction);
            } else {
                $query->orderBy($column, $direction);
            }
        }
        $query->orderByDesc('id');

        return $query;
    }

    /** @param array<string, mixed> $filters
     * @param  list<string>  $columns
     * @return LazyCollection<int, list<string>>
     */
    public function exportRows(array $filters, array $columns): LazyCollection
    {
        return $this->query($filters)->lazy(500)->map(function (IngresoTaller $ingreso) use ($columns): array {
            $equipment = trim(($ingreso->tipo_equipo ?? 'Por identificar').' '.$ingreso->marca);
            $values = [
                'folio' => $ingreso->folio ?? 'Por emitir',
                'tipo_equipo' => filled($ingreso->numero_inventario) ? $equipment.' / '.$ingreso->numero_inventario : $equipment,
                'departamento_nombre' => $ingreso->departamento_nombre ?? 'Por indicar',
                'fecha_ingreso' => $ingreso->fecha_ingreso?->format('d/m/Y H:i') ?? 'Pendiente',
                'estado' => $ingreso->estado(),
            ];

            return array_map(fn (string $column): string => $values[$column], $columns);
        });
    }
}
