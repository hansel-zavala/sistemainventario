<?php

namespace App\Services\Taller;

use App\Models\PaseSalida;
use App\Models\ServicioTaller;
use App\Services\Compartido\RangoFechas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\Rule;

abstract class HojasServicioTable
{
    public const COLUMNS = [
        'id' => 'N.º de hoja',
        'tipo_aparato' => 'Equipo',
        'departamento' => 'Departamento',
        'entrega_en' => 'Fecha de entrega',
        'tecnico_asignado' => 'Técnico de servicio',
    ];

    protected const DOCUMENT_RELATION = '';

    protected const STATUS_COLUMN = '';

    protected const INCLUIR_FOLIO_PASE = false;

    protected const PENDING_STATE = 'pendiente';

    public const STATES = [];

    public const FILTERS = ['tipoEquipo', 'departamento', 'tecnico', 'estado', 'desde', 'hasta'];

    private const FILTER_COLUMNS = [
        'tipoEquipo' => 'tipo_aparato',
        'departamento' => 'departamento',
        'tecnico' => 'tecnico_asignado',
    ];

    public const FILTER_MESSAGES = [
        'hasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
        'desde.date_format' => 'Ingrese una fecha inicial válida.',
        'hasta.date_format' => 'Ingrese una fecha final válida.',
    ];

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, array>
     */
    public static function filterRules(array $filters): array
    {
        return [
            'tipoEquipo' => ['nullable', 'string', 'max:100'],
            'departamento' => ['nullable', 'string', 'max:255'],
            'tecnico' => ['nullable', 'string', 'max:255'],
            'estado' => ['nullable', Rule::in(array_keys(static::STATES))],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', ...(! empty($filters['desde']) ? ['after_or_equal:desde'] : [])],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<ServicioTaller>
     */
    public function query(array $filters): Builder
    {
        $query = ServicioTaller::query()->select([
            'id', 'consecutivo', 'tipo_aparato', 'marca', 'modelo', 'numero_inventario', 'numero_serie', 'departamento',
            'entrega_en', 'tecnico_asignado',
        ])->selectRaw('COALESCE(consecutivo, id) as orden_hoja')->withExists([static::DOCUMENT_RELATION.' as '.static::STATUS_COLUMN]);
        if (static::INCLUIR_FOLIO_PASE) {
            $pases = DB::table('pases_salida')->select('servicio_id as pase_servicio_id')
                ->selectRaw('COALESCE(consecutivo, id) as numero_pase');
            $query->leftJoinSub($pases, 'folios_pase', 'folios_pase.pase_servicio_id', '=', 'servicios_taller.id')
                ->addSelect('folios_pase.numero_pase');
        }

        $search = mb_substr(trim($filters['buscar'] ?? ''), 0, 200);
        $words = preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($words as $word) {
            $term = '%'.$word.'%';
            $query->where(function (Builder $services) use ($term, $word): void {
                $services->whereLike('tipo_aparato', $term)->orWhereLike('marca', $term)
                    ->orWhereLike('modelo', $term)->orWhereLike('numero_inventario', $term)
                    ->orWhereLike('numero_serie', $term)->orWhereLike('departamento', $term)
                    ->orWhereLike('tecnico_asignado', $term)
                    ->orWhereRelation('ingreso', fn (Builder $intakes) => $intakes->whereLike('folio', $term));

                if (preg_match('/^[0-9]{1,18}$/D', $word) === 1) {
                    $services->orWhereRaw('COALESCE(consecutivo, id) = ?', [(int) $word]);
                }
                if (static::INCLUIR_FOLIO_PASE && preg_match('/^PS-([0-9]{1,18})$/iD', $word, $folio) === 1) {
                    $services->orWhere('folios_pase.numero_pase', (int) $folio[1]);
                }
            });
        }

        foreach (self::FILTER_COLUMNS as $field => $column) {
            if (filled($filters[$field] ?? null)) {
                $query->where($column, $filters[$field]);
            }
        }

        match ($filters['estado'] ?? null) {
            'registrado' => $query->has(static::DOCUMENT_RELATION),
            static::PENDING_STATE => $query->doesntHave(static::DOCUMENT_RELATION),
            default => null,
        };

        RangoFechas::aplicar($query, 'entrega_en', $filters);

        $column = $filters['sortColumn'] ?? '';
        $direction = $filters['sortDirection'] ?? '';
        if (isset(static::COLUMNS[$column]) && in_array($direction, ['asc', 'desc'], true)) {
            $query->orderBy($column === 'id' ? 'orden_hoja' : $column, $direction);
        }
        $query->orderByDesc('id');

        return $query;
    }

    /** @return array<string, array<array-key, string>> */
    public function filterOptions(): array
    {
        $options = [];
        foreach (self::FILTER_COLUMNS as $field => $column) {
            $options[$field] = ServicioTaller::query()->whereNotNull($column)->where($column, '<>', '')
                ->distinct()->orderBy($column)->pluck($column, $column)->all();
        }
        $options['estado'] = static::STATES;

        return $options;
    }

    public static function stateLabel(ServicioTaller $service): string
    {
        return static::STATES[$service->{static::STATUS_COLUMN} ? 'registrado' : static::PENDING_STATE];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $columns
     * @return LazyCollection<int, list<string>>
     */
    public function exportRows(array $filters, array $columns): LazyCollection
    {
        return $this->query($filters)->lazy(500)->map(function (ServicioTaller $service) use ($columns): array {
            $equipment = [trim(($service->tipo_aparato ?: 'Tipo sin registrar').' '.$service->marca.' '.$service->modelo)];
            if (filled($service->numero_inventario)) {
                $equipment[] = 'Inventario '.$service->numero_inventario;
            }
            if (filled($service->numero_serie)) {
                $equipment[] = 'Serie '.$service->numero_serie;
            }

            $values = [
                'id' => $service->folio(),
                'tipo_aparato' => implode(' / ', $equipment),
                'departamento' => $service->departamento,
                'entrega_en' => $service->entrega_en->format('d/m/Y H:i'),
                'tecnico_asignado' => $service->tecnico_asignado,
                static::STATUS_COLUMN => static::stateLabel($service),
            ];
            if (static::INCLUIR_FOLIO_PASE) {
                $values['numero_pase'] = $service->numero_pase === null ? '' : PaseSalida::formatearFolio((int) $service->numero_pase);
            }

            return array_map(fn (string $column): string => $values[$column], $columns);
        });
    }
}
