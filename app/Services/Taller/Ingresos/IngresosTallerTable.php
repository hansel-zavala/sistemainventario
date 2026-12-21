<?php

namespace App\Services\Taller\Ingresos;

use App\Models\IngresoTaller;
use App\Services\Compartido\RangoFechas;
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
        'estadoAtencion.in' => 'Seleccione un estado de atención válido.',
        'etapaAtencion.in' => 'Seleccione una etapa de atención válida.',
    ];

    public const ESTADOS_ATENCION = [
        'en_proceso' => 'En proceso',
        'emitidos_sin_pase' => 'Ingresos emitidos sin pase de salida',
        'completadas' => 'Completadas',
    ];

    private const ATENCION_COMPLETADA = 5;

    private const ETAPA_PASE_SALIDA = 4;

    public const ETAPAS_ATENCION = [
        1 => 'Ingreso',
        2 => 'Servicio',
        3 => 'Diagnóstico',
        self::ETAPA_PASE_SALIDA => 'Pase de salida',
    ];

    /** @return array<string, string> */
    public static function columns(bool $enAtencion): array
    {
        return $enAtencion ? array_replace(self::COLUMNS, ['estado' => 'Etapa actual']) : self::COLUMNS;
    }

    public static function etapaAtencion(IngresoTaller $ingreso): string
    {
        return self::atencionCompletada($ingreso) ? 'Completada' : self::ETAPAS_ATENCION[(int) $ingreso->etapa_atencion];
    }

    public static function atencionCompletada(IngresoTaller $ingreso): bool
    {
        return (int) $ingreso->etapa_atencion === self::ATENCION_COMPLETADA;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, array>
     */
    public static function filterRules(array $filters, bool $enAtencion = false): array
    {
        return [
            'tipoEquipo' => ['nullable', 'string', 'max:100'],
            'departamentoId' => ['nullable', 'bail', 'integer', 'exists:departamentos,id'],
            'filtroEstado' => ['nullable', Rule::in(array_keys(IngresoTaller::ESTADOS_INGRESO))],
            ...($enAtencion ? [
                'estadoAtencion' => ['nullable', Rule::in(array_keys(self::ESTADOS_ATENCION))],
                'etapaAtencion' => ['nullable', Rule::in(array_keys(self::ETAPAS_ATENCION))],
            ] : []),
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', ...(! empty($filters['desde']) ? ['after_or_equal:desde'] : [])],
        ];
    }

    /** @param array<string, mixed> $filters
     * @return Builder<IngresoTaller>
     */
    public function query(array $filters, bool $enAtencion = false): Builder
    {
        $search = mb_substr(trim($filters['buscar'] ?? ''), 0, 100);
        $query = IngresoTaller::query()->select([
            'ingresos_taller.id', 'ingresos_taller.folio', 'ingresos_taller.tipo_equipo', 'ingresos_taller.marca',
            'ingresos_taller.numero_inventario', 'ingresos_taller.departamento_nombre', 'ingresos_taller.fecha_ingreso', 'ingresos_taller.firmado_en',
        ]);

        if ($enAtencion) {
            $this->agregarEtapaAtencion($query, $filters['estadoAtencion'] ?? null, $filters['etapaAtencion'] ?? null);
        }

        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(fn (Builder $ingresos) => $ingresos->whereLike('ingresos_taller.folio', $term)
                ->orWhereLike('ingresos_taller.numero_inventario', $term)
                ->orWhereRelation('equipoTaller.equipo', fn (Builder $equipment) => $equipment->whereLike('numero_inventario', $term)));
        }

        foreach (['tipoEquipo' => 'tipo_equipo', 'departamentoId' => 'departamento_id'] as $filter => $column) {
            if (filled($filters[$filter] ?? null)) {
                $query->where($column, $filters[$filter]);
            }
        }

        match ($filters['filtroEstado'] ?? null) {
            'borrador' => $query->whereNull('ingresos_taller.folio')->whereNull('ingresos_taller.firmado_en'),
            'pendiente' => $query->whereNotNull('ingresos_taller.folio')->whereNull('ingresos_taller.firmado_en'),
            'firmado' => $query->whereNotNull('ingresos_taller.firmado_en'),
            default => null,
        };

        RangoFechas::aplicar($query, 'fecha_ingreso', $filters);

        $column = $filters['sortColumn'] ?? '';
        $direction = $filters['sortDirection'] ?? '';
        if (isset(self::COLUMNS[$column]) && in_array($direction, ['asc', 'desc'], true)) {
            if ($column === 'estado' && $enAtencion) {
                $query->orderBy('etapa_atencion', $direction);
            } elseif ($column === 'estado') {
                $query->selectRaw('CASE WHEN firmado_en IS NOT NULL THEN 1 WHEN folio IS NOT NULL THEN 2 ELSE 0 END as estado_orden')
                    ->orderBy('estado_orden', $direction);
            } elseif ($column === 'folio') {
                $query->orderByRaw('CAST(SUBSTR(ingresos_taller.folio, 3) AS DECIMAL(19, 0)) '.$direction);
            } else {
                $query->orderBy('ingresos_taller.'.$column, $direction);
            }
        }
        $query->orderByDesc('ingresos_taller.id');

        return $query;
    }

    /** @param Builder<IngresoTaller> $query */
    private function agregarEtapaAtencion(Builder $query, ?string $estado, int|string|null $filtroEtapa): void
    {
        $etapa = <<<'SQL'
            CASE
                WHEN ingresos_taller.folio IS NULL OR ingresos_taller.firmado_en IS NULL THEN 1
                WHEN pase.id IS NOT NULL THEN 5
                WHEN diagnostico.id IS NOT NULL OR servicio.diagnostico_requerido IS FALSE THEN 4
                WHEN servicio.diagnostico_requerido IS TRUE THEN 3
                ELSE 2
            END
            SQL;

        $query->leftJoin('servicios_taller as servicio', 'servicio.ingreso_id', '=', 'ingresos_taller.id')
            ->leftJoin('diagnosticos_taller as diagnostico', 'diagnostico.servicio_id', '=', 'servicio.id')
            ->leftJoin('pases_salida as pase', 'pase.servicio_id', '=', 'servicio.id')
            ->selectRaw($etapa.' as etapa_atencion');

        match ($estado) {
            'en_proceso' => $query->whereRaw("($etapa) < ?", [self::ATENCION_COMPLETADA]),
            'emitidos_sin_pase' => $query->whereNotNull('ingresos_taller.folio')->whereNull('pase.id'),
            'completadas' => $query->whereRaw("($etapa) = ?", [self::ATENCION_COMPLETADA]),
            default => null,
        };

        if (filled($filtroEtapa)) {
            $numeroEtapa = (int) $filtroEtapa;
            if ($numeroEtapa === self::ETAPA_PASE_SALIDA) {
                $query->whereRaw("($etapa) in (?, ?)", [self::ETAPA_PASE_SALIDA, self::ATENCION_COMPLETADA]);
            } else {
                $query->whereRaw("($etapa) = ?", [$numeroEtapa]);
            }
        }
    }

    /** @param array<string, mixed> $filters
     * @param  list<string>  $columns
     * @return LazyCollection<int, list<string>>
     */
    public function exportRows(array $filters, array $columns, bool $enAtencion = false): LazyCollection
    {
        return $this->query($filters, $enAtencion)->lazy(500)->map(function (IngresoTaller $ingreso) use ($columns, $enAtencion): array {
            $equipment = trim(($ingreso->tipo_equipo ?? 'Por identificar').' '.$ingreso->marca);
            $values = [
                'folio' => $ingreso->folio ?? 'Por emitir',
                'tipo_equipo' => filled($ingreso->numero_inventario) ? $equipment.' / '.$ingreso->numero_inventario : $equipment,
                'departamento_nombre' => $ingreso->departamento_nombre ?? 'Por indicar',
                'fecha_ingreso' => $ingreso->fecha_ingreso?->format('d/m/Y H:i') ?? 'Pendiente',
                'estado' => $enAtencion ? self::etapaAtencion($ingreso) : $ingreso->estado(),
            ];

            return array_map(fn (string $column): string => $values[$column], $columns);
        });
    }
}
