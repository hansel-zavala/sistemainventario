<?php

namespace App\Services\Movimientos;

use App\Models\Auditoria;
use App\Models\DiagnosticoTaller;
use App\Models\Equipo;
use App\Models\Herramienta;
use App\Models\IngresoTaller;
use App\Models\Insumo;
use App\Models\PaseSalida;
use App\Models\ServicioTaller;
use App\Models\Tinta;
use App\Services\Compartido\RangoFechas;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\Rule;
use stdClass;

class HistorialMovimientosTable
{
    private const EQUIPMENT_CODE = "COALESCE(e.numero_inventario, e.numero_serie, e.modelo, 'Sin identificacion')";

    public const FUENTE_INGRESOS = 'auditoria_ingreso';

    public const FUENTE_SERVICIOS = 'auditoria_servicio';

    public const FUENTE_DIAGNOSTICOS = 'auditoria_diagnostico';

    public const FUENTE_PASES = 'auditoria_pase_salida';

    private const MODELOS_TALLER = [
        self::FUENTE_INGRESOS => IngresoTaller::class,
        self::FUENTE_SERVICIOS => ServicioTaller::class,
        self::FUENTE_DIAGNOSTICOS => DiagnosticoTaller::class,
        self::FUENTE_PASES => PaseSalida::class,
    ];

    public const TYPES = [
        'apertura' => 'Apertura', 'entrada' => 'Entrada', 'salida' => 'Salida', 'prestamo' => 'Préstamo', 'devolucion' => 'Devolución', 'recarga' => 'Recarga',
        'creacion_ingreso' => 'Creación de ingreso', 'edicion_ingreso' => 'Edición de ingreso',
        'creacion_servicio' => 'Creación de servicio', 'edicion_servicio' => 'Edición de servicio',
        'creacion_diagnostico' => 'Creación de diagnóstico', 'edicion_diagnostico' => 'Edición de diagnóstico',
        'creacion_pase_salida' => 'Creación de pase de salida', 'edicion_pase_salida' => 'Edición de pase de salida',
    ];

    public const ITEMS = [
        'equipo' => 'Equipo tecnológico', 'herramienta' => 'Herramienta', 'insumo' => 'Insumo', 'tinta' => 'Tinta',
        'ingreso_taller' => 'Ingreso de taller', 'servicio_taller' => 'Hoja de servicio', 'diagnostico_taller' => 'Diagnóstico técnico',
        'pase_salida_taller' => 'Pase de salida',
    ];

    public const COLUMNS = ['fecha' => 'Fecha', 'tipo' => 'Movimiento', 'articulo' => 'Artículo', 'cantidad' => 'Cantidad', 'responsable' => 'Responsable', 'detalle' => 'Detalles'];

    public const EXPORT_COLUMNS = [
        'fecha' => 'Fecha', 'tipo' => 'Movimiento', 'articulo' => 'Artículo', 'tipo_item' => 'Tipo de artículo',
        'cantidad' => 'Cantidad', 'unidad' => 'Unidad', 'responsable' => 'Responsable',
        'anterior' => 'Existencia anterior', 'posterior' => 'Existencia posterior', 'detalle' => 'Detalles',
    ];

    public static function filterRules(array $filters): array
    {
        $rules = MovimientosTable::filterRules($filters);
        unset($rules['tipoArticulo']);

        return [
            ...$rules,
            'buscar' => ['nullable', 'string', 'max:200'],
            'filtroTipo' => ['nullable', 'string', Rule::in(array_keys(self::TYPES))],
            'filtroArticuloTipo' => ['nullable', 'string', Rule::in(array_keys(self::ITEMS))],
            'filtroResponsable' => ['nullable', 'bail', 'integer', 'exists:users,id'],
        ];
    }

    public static function esFuenteTaller(string $fuente): bool
    {
        return isset(self::MODELOS_TALLER[$fuente]);
    }

    public static function permisoTaller(string $fuente): string
    {
        return match ($fuente) {
            self::FUENTE_INGRESOS => 'taller.ingresos.ver',
            self::FUENTE_SERVICIOS => 'taller.servicio.ver',
            self::FUENTE_DIAGNOSTICOS => 'taller.diagnostico.ver',
            self::FUENTE_PASES => 'taller.pases.ver',
        };
    }

    public function query(array $filters): Builder
    {
        $events = $this->events(filtros: $filters);
        if (Gate::allows('acceder-taller')) {
            foreach (array_keys(self::MODELOS_TALLER) as $fuente) {
                if (Gate::allows(self::permisoTaller($fuente))) {
                    $taller = $this->workshopEvents($fuente);
                    RangoFechas::aplicar($taller, 'a.created_at', $filters);
                    $events->unionAll($taller);
                }
            }
        }

        $query = DB::query()->fromSub($events, 'eventos')
            ->leftJoin('users as u', 'u.id', '=', 'eventos.responsable_id')
            ->select('eventos.*', 'u.name as responsable');

        $search = trim($filters['buscar'] ?? '');
        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(fn (Builder $events) => $events->where('eventos.articulo', 'like', $term)
                ->orWhere('eventos.identificadores', 'like', $term)
                ->orWhere('eventos.detalle', 'like', $term)
                ->orWhere('u.name', 'like', $term));
        }

        foreach (['filtroTipo' => 'tipo', 'filtroArticuloTipo' => 'tipo_item', 'filtroResponsable' => 'responsable_id'] as $filter => $column) {
            if (! empty($filters[$filter])) {
                $query->where('eventos.'.$column, $filter === 'filtroResponsable' ? (int) $filters[$filter] : $filters[$filter]);
            }
        }

        $direction = ($filters['orden'] ?? MovimientosTable::DEFAULT_ORDER) === 'antiguos' ? 'asc' : 'desc';
        $query->orderBy('eventos.fecha', $direction)->orderBy('eventos.tipo', $direction)
            ->orderBy('eventos.origen_id', $direction)->orderBy('eventos.fuente', $direction);

        return $query;
    }

    public function detail(string $source, int $id): ?stdClass
    {
        $event = $this->query([])
            ->where('eventos.fuente', $source)
            ->where('eventos.origen_id', $id)
            ->first();

        if ($event !== null && self::esFuenteTaller($source)) {
            $modelo = self::MODELOS_TALLER[$source];
            $audit = Auditoria::query()->where('modelo', $modelo)->find($id);
            if ($audit === null) {
                return null;
            }

            $event->campos = [];
            foreach ($modelo::CAMPOS_HISTORIAL as $campo => $etiqueta) {
                if (array_key_exists($campo, $audit->valores_nuevos ?? [])) {
                    $event->campos[] = [
                        'etiqueta' => $etiqueta,
                        'anterior' => $this->workshopValue($campo, $audit->valores_anteriores[$campo] ?? null),
                        'nuevo' => $this->workshopValue($campo, $audit->valores_nuevos[$campo]),
                    ];
                }
            }
        }

        return $event;
    }

    public function exportRows(array $filters, array $columns): LazyCollection
    {
        return $this->query($filters)->lazy(500)->map(function (stdClass $event) use ($columns): array {
            $values = [
                'fecha' => Carbon::parse($event->fecha)->format('d/m/Y H:i'),
                'tipo' => self::TYPES[$event->tipo] ?? $event->tipo,
                'articulo' => $event->articulo,
                'tipo_item' => self::ITEMS[$event->tipo_item] ?? $event->tipo_item,
                'cantidad' => $this->quantity($event->cantidad),
                'unidad' => $event->unidad,
                'responsable' => $event->responsable ?? 'Usuario no disponible',
                'anterior' => $this->quantity($event->anterior),
                'posterior' => $this->quantity($event->posterior),
                'detalle' => $event->detalle,
            ];

            return array_map(fn (string $column): string => $values[$column], $columns);
        });
    }

    public function equipmentTimeline(int $equipoId): Builder
    {
        $disponibilidad = DB::query()->fromSub($this->events($equipoId), 'disponibilidad')
            ->select('fecha', 'tipo', 'responsable_id', 'origen_id', 'fuente');

        $cambios = Auditoria::query()
            ->where('modelo', Equipo::class)
            ->where('registro_id', $equipoId)
            ->whereIn('accion', ['actualizacion', 'activacion', 'desactivacion'])
            ->selectRaw("created_at as fecha, accion as tipo, usuario_id as responsable_id, id as origen_id, 'auditoria' as fuente");

        return DB::query()->fromSub($disponibilidad->unionAll($cambios->toBase()), 'eventos')
            ->leftJoin('users as u', 'u.id', '=', 'eventos.responsable_id')
            ->select('eventos.fecha', 'eventos.tipo', 'eventos.origen_id', 'eventos.fuente', 'u.name as responsable')
            ->orderByDesc('eventos.fecha')
            ->orderByDesc('eventos.origen_id')
            ->orderBy('eventos.fuente');
    }

    /** @return LengthAwarePaginator<int, stdClass> */
    public function toolTimeline(int $herramientaId): LengthAwarePaginator
    {
        return $this->stockTimeline($this->events(herramientaId: $herramientaId), Herramienta::class, $herramientaId, 'movimientosHerramienta', 'También se actualizaron datos de la herramienta.');
    }

    /** @return LengthAwarePaginator<int, stdClass> */
    public function supplyTimeline(int $insumoId): LengthAwarePaginator
    {
        $operaciones = $this->inventoryEvents()
            ->where('d.tipo_item', 'insumo')
            ->where('d.item_id', $insumoId);

        return $this->stockTimeline($operaciones, Insumo::class, $insumoId, 'movimientosInsumo', 'También se actualizaron datos del insumo.');
    }

    /** @return LengthAwarePaginator<int, stdClass> */
    public function inkTimeline(int $tintaId): LengthAwarePaginator
    {
        $operaciones = $this->inventoryEvents()
            ->where('d.tipo_item', 'tinta')
            ->where('d.item_id', $tintaId)
            ->unionAll($this->refillEvents()->where('rd.tinta_id', $tintaId));

        return $this->stockTimeline($operaciones, Tinta::class, $tintaId, 'movimientosTinta', 'También se actualizaron datos de la tinta.');
    }

    /** @return LengthAwarePaginator<int, stdClass> */
    private function stockTimeline(Builder $operaciones, string $modelo, int $id, string $pagina, string $detalleActualizacion): LengthAwarePaginator
    {
        $operaciones = DB::query()->fromSub($operaciones, 'operaciones')
            ->select('fecha', 'tipo', 'responsable_id', 'origen_id', 'fuente', 'cantidad', 'unidad', 'anterior', 'posterior', 'detalle')
            ->selectRaw('NULL as cambios');

        $auditorias = Auditoria::query()
            ->where('modelo', $modelo)
            ->where('registro_id', $id)
            ->whereIn('accion', ['actualizacion', 'activacion', 'desactivacion'])
            ->selectRaw("created_at as fecha, accion as tipo, usuario_id as responsable_id, id as origen_id,
                'auditoria' as fuente, NULL as cantidad, NULL as unidad, NULL as anterior, NULL as posterior, '' as detalle, valores_nuevos as cambios");

        return DB::query()->fromSub($operaciones->unionAll($auditorias->toBase()), 'eventos')
            ->leftJoin('users as u', 'u.id', '=', 'eventos.responsable_id')
            ->select('eventos.*', 'u.name as responsable')
            ->orderByDesc('eventos.fecha')
            ->orderByDesc('eventos.origen_id')
            ->orderBy('eventos.fuente')
            ->paginate(10, pageName: $pagina)
            ->through(function (stdClass $evento) use ($detalleActualizacion): stdClass {
                if ($evento->tipo === 'actualizacion') {
                    $cambios = json_decode($evento->cambios ?? '{}', true);
                    if (isset($cambios['activo'])) {
                        $evento->tipo = $cambios['activo'] ? 'activacion' : 'desactivacion';
                        $evento->detalle = count($cambios) > 1 ? $detalleActualizacion : '';
                    }
                }
                unset($evento->cambios);

                return $evento;
            });
    }

    private function quantity(string|int|float|null $value): string
    {
        return $value === null ? '' : number_format((float) $value, 2, '.', '');
    }

    private function workshopValue(string $campo, string|int|bool|null $valor): string
    {
        if ($campo === 'diagnostico_requerido') {
            return $valor === null ? 'Pendiente de responder' : ($valor ? 'Sí' : 'No');
        }

        if ($valor === null || $valor === '') {
            return 'Sin registrar';
        }

        return match ($campo) {
            'fecha_ingreso', 'entrega_en', 'recepcion_en' => Carbon::parse($valor)->setTimezone(config('app.timezone'))->format('d/m/Y H:i'),
            'fecha', 'fecha_salida' => Carbon::parse($valor)->setTimezone(config('app.timezone'))->format('d/m/Y'),
            'alta_inventario', 'autoriza_respaldo' => $valor ? 'Sí' : 'No',
            default => (string) $valor,
        };
    }

    private function workshopEvents(string $fuente): Builder
    {
        $eventos = DB::table('auditorias as a')
            ->where('a.modelo', self::MODELOS_TALLER[$fuente])
            ->whereIn('a.accion', ['creacion', 'actualizacion']);

        if ($fuente === self::FUENTE_INGRESOS) {
            $eventos->leftJoin('ingresos_taller as i', 'i.id', '=', 'a.registro_id');
            $referencia = $this->concat("'Ingreso #'", 'a.registro_id');
            $articulo = "COALESCE(i.folio, {$referencia})";
            $identificadores = $this->concat($referencia, "' '", "COALESCE(i.folio, '')");
            $tipo = 'ingreso';
            $nombre = 'ingreso';
        } elseif ($fuente === self::FUENTE_SERVICIOS) {
            $eventos->leftJoin('servicios_taller as s', 's.id', '=', 'a.registro_id');
            $folio = $this->folioNumerico('COALESCE(s.consecutivo, a.registro_id)');
            $articulo = $this->concat("'Hoja '", $folio);
            $identificadores = $this->concat("'Servicio #'", 'a.registro_id', "' '", $folio);
            $tipo = 'servicio';
            $nombre = 'servicio';
        } elseif ($fuente === self::FUENTE_DIAGNOSTICOS) {
            $eventos->leftJoin('diagnosticos_taller as d', 'd.id', '=', 'a.registro_id');
            $eventos->leftJoin('servicios_taller as s', 's.id', '=', 'd.servicio_id');
            $folio = $this->folioNumerico('COALESCE(s.consecutivo, d.servicio_id)');
            $articulo = $this->concat("'Diagnóstico #'", 'a.registro_id');
            $identificadores = $this->concat($articulo, "' '", "COALESCE({$folio}, '')");
            $tipo = 'diagnostico';
            $nombre = 'diagnóstico';
        } else {
            $eventos->leftJoin('pases_salida as ps', 'ps.id', '=', 'a.registro_id');
            $eventos->leftJoin('servicios_taller as s', 's.id', '=', 'ps.servicio_id');
            $folio = $this->folioNumerico('COALESCE(s.consecutivo, ps.servicio_id)');
            $articulo = $this->concat("'PS-'", $this->folioNumerico('COALESCE(ps.consecutivo, a.registro_id)'));
            $identificadores = $this->concat($articulo, "' '", "COALESCE({$folio}, '')");
            $tipo = 'pase_salida';
            $nombre = 'pase de salida';
        }

        return $eventos->selectRaw("
                a.created_at AS fecha,
                CASE WHEN a.accion = 'creacion' THEN ? ELSE ? END AS tipo,
                ? AS tipo_item,
                a.registro_id AS item_id,
                {$articulo} AS articulo,
                NULL AS cantidad,
                '' AS unidad,
                NULL AS anterior,
                NULL AS posterior,
                a.usuario_id AS responsable_id,
                CASE WHEN a.accion = 'creacion' THEN ? ELSE ? END AS detalle,
                a.id AS origen_id,
                ? AS fuente,
                {$identificadores} AS identificadores,
                a.registro_id AS referencia_id,
                NULL AS observaciones,
                NULL AS departamento,
                NULL AS motivo,
                NULL AS receptor,
                NULL AS fecha_prevista,
                NULL AS numero_inventario,
                NULL AS color,
                NULL AS nivel_anterior,
                NULL AS nivel_posterior
            ", [
            'creacion_'.$tipo, 'edicion_'.$tipo, $tipo.'_taller',
            'Datos iniciales del '.$nombre, 'Cambios del '.$nombre, $fuente,
        ]);
    }

    private function folioNumerico(string $columna): string
    {
        $id = $this->concat("''", $columna);

        return $this->concat("SUBSTR('000000', 1, CASE WHEN LENGTH({$id}) < 6 THEN 6 - LENGTH({$id}) ELSE 0 END)", $id);
    }

    private function concat(string ...$expressions): string
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return '('.implode(' || ', $expressions).')';
        }

        return 'CONCAT('.implode(', ', $expressions).')';
    }

    private function inkLabel(): string
    {
        return $this->concat("COALESCE(t.nombre, 'Tinta no disponible')", "' - '", "COALESCE(t.color, '')");
    }

    public function inventoryEvents(): Builder
    {
        $inkLabel = $this->inkLabel();

        return DB::table(
            'movimiento_inventario_detalles as d'
        )
            ->join(
                'movimientos_inventario as m',
                'm.id',
                '=',
                'd.movimiento_inventario_id'
            )
            ->leftJoin('herramientas as h', function ($join) {
                $join->on('h.id', '=', 'd.item_id')
                    ->where('d.tipo_item', '=', 'herramienta');
            })
            ->leftJoin('insumos as i', function ($join) {
                $join->on('i.id', '=', 'd.item_id')
                    ->where('d.tipo_item', '=', 'insumo');
            })
            ->leftJoin('tintas as t', function ($join) {
                $join->on('t.id', '=', 'd.item_id')
                    ->where('d.tipo_item', '=', 'tinta');
            })
            ->leftJoin('departamentos as dep', 'dep.id', '=', 'm.departamento_destino_id')
            ->whereIn('m.tipo', [
                'apertura',
                'entrada',
                'salida',
            ])
            ->selectRaw("
                m.fecha_movimiento AS fecha,
                m.tipo AS tipo,
                d.tipo_item AS tipo_item,
                d.item_id AS item_id,
                CASE
                    WHEN d.tipo_item = 'herramienta'
                        THEN COALESCE(h.nombre, 'Herramienta no disponible')
                    WHEN d.tipo_item = 'insumo'
                        THEN COALESCE(i.nombre, 'Insumo no disponible')
                    WHEN d.tipo_item = 'tinta'
                        THEN {$inkLabel}
                    ELSE 'Articulo no disponible'
                END AS articulo,
                d.cantidad AS cantidad,
                CASE
                    WHEN d.tipo_item = 'tinta'
                        THEN 'botellas'
                    ELSE 'unidades'
                END AS unidad,
                d.existencia_anterior AS anterior,
                d.existencia_posterior AS posterior,
                m.registrado_por AS responsable_id,
                COALESCE(m.observaciones, '') AS detalle,
                d.id AS origen_id,
                'inventario' AS fuente,
                COALESCE(h.codigo_interno, '') AS identificadores,
                m.id AS referencia_id,
                m.observaciones AS observaciones,
                dep.nombre AS departamento,
                m.motivo AS motivo,
                m.persona_recibe AS receptor,
                NULL AS fecha_prevista,
                NULL AS numero_inventario,
                NULL AS color,
                NULL AS nivel_anterior,
                NULL AS nivel_posterior
            ");
    }

    private function equipmentIdentifiers(): string
    {
        return $this->concat("COALESCE(e.numero_inventario, '')", "' '", "COALESCE(e.numero_serie, '')", "' '", "COALESCE(e.modelo, '')");
    }

    private function refillEvents(): Builder
    {
        $inkLabel = $this->inkLabel();
        $equipmentIdentifiers = $this->equipmentIdentifiers();
        $observations = "TRIM(COALESCE(r.observaciones, ''))";
        $observationsWithSeparator = $this->concat("' | '", $observations);
        $refillDescription = $this->concat("'Recarga #'", 'r.id', "' | Impresora: '", self::EQUIPMENT_CODE,
            "' | Nivel de impresora: '", 'rd.porcentaje_antes', "'% a '", 'rd.porcentaje_despues', "'%'",
            "CASE WHEN {$observations} = '' THEN '' ELSE {$observationsWithSeparator} END");

        return DB::table(
            'recarga_tinta_detalles as rd'
        )
            ->join(
                'recargas_tinta as r',
                'r.id',
                '=',
                'rd.recarga_tinta_id'
            )
            ->leftJoin(
                'tintas as t',
                't.id',
                '=',
                'rd.tinta_id'
            )
            ->leftJoin(
                'equipos as e',
                'e.id',
                '=',
                'r.equipo_id'
            )
            ->selectRaw("
                r.created_at AS fecha,
                'recarga' AS tipo,
                'tinta' AS tipo_item,
                rd.tinta_id AS item_id,
                {$inkLabel} AS articulo,
                rd.porcentaje_agregado AS cantidad,
                '% de botella' AS unidad,
                NULL AS anterior,
                NULL AS posterior,
                r.realizado_por AS responsable_id,
                {$refillDescription} AS detalle,
                rd.id AS origen_id,
                'recargas' AS fuente,
                {$equipmentIdentifiers} AS identificadores,
                r.id AS referencia_id,
                r.observaciones AS observaciones,
                NULL AS departamento,
                NULL AS motivo,
                NULL AS receptor,
                NULL AS fecha_prevista,
                e.numero_inventario AS numero_inventario,
                t.color AS color,
                rd.porcentaje_antes AS nivel_anterior,
                rd.porcentaje_despues AS nivel_posterior
            ");
    }

    /**
     * @param  list<string>  $tipos
     * @return list<stdClass>
     */
    public function recientes(array $tipos, int $limite): array
    {
        $consultas = [];
        $inventario = array_intersect($tipos, ['apertura', 'entrada', 'salida']);
        if ($inventario !== []) {
            $consultas[] = $this->inventoryEvents()->whereIn('m.tipo', $inventario);
        }
        if (in_array('recarga', $tipos, true)) {
            $consultas[] = $this->refillEvents();
        }
        if (array_intersect($tipos, ['prestamo', 'devolucion'])) {
            [$prestamos, $devoluciones, $historicas] = $this->loanEvents();
            if (in_array('prestamo', $tipos, true)) {
                $consultas[] = $prestamos;
            }
            if (in_array('devolucion', $tipos, true)) {
                $consultas[] = $devoluciones;
                $consultas[] = $historicas;
            }
        }
        foreach ([self::FUENTE_INGRESOS => 'ingreso', self::FUENTE_SERVICIOS => 'servicio',
            self::FUENTE_DIAGNOSTICOS => 'diagnostico', self::FUENTE_PASES => 'pase_salida'] as $fuente => $tipo) {
            if (in_array('creacion_'.$tipo, $tipos, true)) {
                $consultas[] = $this->workshopEvents($fuente);
            }
        }

        $union = null;
        foreach ($consultas as $consulta) {
            $grupo = DB::query()->fromSub($consulta, 'e')
                ->select('fecha', 'tipo', 'fuente', 'referencia_id', 'responsable_id')
                ->selectRaw('MAX(origen_id) as origen_id, MIN(articulo) as articulo, COUNT(*) as lineas')
                ->groupBy('fecha', 'tipo', 'fuente', 'referencia_id', 'responsable_id')
                ->groupByRaw("CASE WHEN fuente LIKE 'auditoria%' THEN e.origen_id ELSE 0 END")
                ->orderByDesc('fecha')->orderByDesc('origen_id')->limit($limite);
            $ultimos = DB::query()->fromSub($grupo, 'ultimos');
            $union = $union === null ? $ultimos : $union->unionAll($ultimos);
        }
        if ($union === null) {
            return [];
        }

        return DB::query()->fromSub($union, 'e')->leftJoin('users as u', 'u.id', '=', 'e.responsable_id')
            ->select('e.*', 'u.name as responsable')->orderByDesc('fecha')->orderByDesc('origen_id')
            ->orderBy('fuente')->limit($limite)->get()->all();
    }

    /** @return array{Builder, Builder, Builder} */
    private function loanEvents(): array
    {
        $equipmentLabel = $this->concat("'Equipo: '", self::EQUIPMENT_CODE);
        $assetIdentifiers = $this->concat("COALESCE(h.codigo_interno, '')", "' '", $this->equipmentIdentifiers());
        $loanDescription = $this->concat("'Prestamo #'", 'p.id', "' | Departamento: '", "COALESCE(dep.nombre, 'No disponible')",
            "' | Recibe: '", "COALESCE(p.persona_recibe, 'No especificado')");
        $returnDescription = $this->concat("'Devolucion del prestamo #'", 'p.id', "' | '", "COALESCE(dv.observaciones, '')");
        $legacyDescription = $this->concat("'Devolucion historica del prestamo #'", 'p.id');

        // 2. Préstamos de herramientas y equipos.
        $prestamos = DB::table('prestamo_detalles as pd')
            ->join('prestamos as p', 'p.id', '=', 'pd.prestamo_id')
            ->whereNotIn('p.estado', ['pendiente_firma', 'cancelado'])
            ->leftJoin(
                'herramientas as h',
                'h.id',
                '=',
                'pd.herramienta_id'
            )
            ->leftJoin(
                'equipos as e',
                'e.id',
                '=',
                'pd.equipo_id'
            )
            ->leftJoin(
                'departamentos as dep',
                'dep.id',
                '=',
                'p.departamento_destino_id'
            )
            ->selectRaw("
                p.fecha_prestamo AS fecha,
                'prestamo' AS tipo,
                CASE
                    WHEN pd.herramienta_id IS NOT NULL
                        THEN 'herramienta'
                    ELSE 'equipo'
                END AS tipo_item,
                COALESCE(pd.herramienta_id, pd.equipo_id) AS item_id,
                CASE
                    WHEN pd.herramienta_id IS NOT NULL
                        THEN COALESCE(h.nombre, 'Herramienta no disponible')
                    ELSE {$equipmentLabel}
                END AS articulo,
                pd.cantidad_prestada AS cantidad,
                'unidades' AS unidad,
                NULL AS anterior,
                NULL AS posterior,
                p.registrado_por AS responsable_id,
                {$loanDescription} AS detalle,
                pd.id AS origen_id,
                'prestamos' AS fuente,
                {$assetIdentifiers} AS identificadores,
                p.id AS referencia_id,
                p.observaciones AS observaciones,
                dep.nombre AS departamento,
                NULL AS motivo,
                p.persona_recibe AS receptor,
                p.fecha_prevista_devolucion AS fecha_prevista,
                NULL AS numero_inventario,
                NULL AS color,
                NULL AS nivel_anterior,
                NULL AS nivel_posterior
            ");

        // 3. Devoluciones parciales y completas.
        $devoluciones = DB::table(
            'prestamo_devoluciones as dv'
        )
            ->join(
                'prestamo_detalles as pd',
                'pd.id',
                '=',
                'dv.prestamo_detalle_id'
            )
            ->join(
                'prestamos as p',
                'p.id',
                '=',
                'pd.prestamo_id'
            )
            ->leftJoin(
                'herramientas as h',
                'h.id',
                '=',
                'pd.herramienta_id'
            )
            ->leftJoin(
                'equipos as e',
                'e.id',
                '=',
                'pd.equipo_id'
            )
            ->selectRaw("
                dv.fecha_devolucion AS fecha,
                'devolucion' AS tipo,
                CASE
                    WHEN pd.herramienta_id IS NOT NULL
                        THEN 'herramienta'
                    ELSE 'equipo'
                END AS tipo_item,
                COALESCE(pd.herramienta_id, pd.equipo_id) AS item_id,
                CASE
                    WHEN pd.herramienta_id IS NOT NULL
                        THEN COALESCE(h.nombre, 'Herramienta no disponible')
                    ELSE {$equipmentLabel}
                END AS articulo,
                dv.cantidad AS cantidad,
                'unidades' AS unidad,
                NULL AS anterior,
                NULL AS posterior,
                dv.recibido_por AS responsable_id,
                {$returnDescription} AS detalle,
                dv.id AS origen_id,
                'devoluciones' AS fuente,
                {$assetIdentifiers} AS identificadores,
                p.id AS referencia_id,
                dv.observaciones AS observaciones,
                NULL AS departamento,
                NULL AS motivo,
                NULL AS receptor,
                NULL AS fecha_prevista,
                NULL AS numero_inventario,
                NULL AS color,
                NULL AS nivel_anterior,
                NULL AS nivel_posterior
            ");

        /*
         * Devoluciones antiguas.
         * Estas se registraron antes de crear
         * la tabla de eventos de devolución.
         */
        $devolucionesAntiguas = DB::table(
            'prestamo_detalles as pd'
        )
            ->join(
                'prestamos as p',
                'p.id',
                '=',
                'pd.prestamo_id'
            )
            ->leftJoin(
                'herramientas as h',
                'h.id',
                '=',
                'pd.herramienta_id'
            )
            ->leftJoin(
                'equipos as e',
                'e.id',
                '=',
                'pd.equipo_id'
            )
            ->where('pd.estado', 'devuelto')
            ->whereNotNull('pd.fecha_devolucion')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('prestamo_devoluciones as dv')
                    ->whereColumn(
                        'dv.prestamo_detalle_id',
                        'pd.id'
                    );
            })
            ->selectRaw("
                pd.fecha_devolucion AS fecha,
                'devolucion' AS tipo,
                CASE
                    WHEN pd.herramienta_id IS NOT NULL
                        THEN 'herramienta'
                    ELSE 'equipo'
                END AS tipo_item,
                COALESCE(pd.herramienta_id, pd.equipo_id) AS item_id,
                CASE
                    WHEN pd.herramienta_id IS NOT NULL
                        THEN COALESCE(h.nombre, 'Herramienta no disponible')
                    ELSE {$equipmentLabel}
                END AS articulo,
                pd.cantidad_devuelta AS cantidad,
                'unidades' AS unidad,
                NULL AS anterior,
                NULL AS posterior,
                pd.recibido_por AS responsable_id,
                {$legacyDescription} AS detalle,
                pd.id AS origen_id,
                'devoluciones_historicas' AS fuente,
                {$assetIdentifiers} AS identificadores,
                p.id AS referencia_id,
                pd.observaciones_devolucion AS observaciones,
                NULL AS departamento,
                NULL AS motivo,
                NULL AS receptor,
                NULL AS fecha_prevista,
                NULL AS numero_inventario,
                NULL AS color,
                NULL AS nivel_anterior,
                NULL AS nivel_posterior
            ");

        return [$prestamos, $devoluciones, $devolucionesAntiguas];
    }

    /** @param array<string, mixed> $filtros */
    private function events(?int $equipoId = null, ?int $herramientaId = null, array $filtros = []): Builder
    {
        $inventario = $this->inventoryEvents();
        [$prestamos, $devoluciones, $devolucionesAntiguas] = $this->loanEvents();
        RangoFechas::aplicar($inventario, 'm.fecha_movimiento', $filtros);
        RangoFechas::aplicar($prestamos, 'p.fecha_prestamo', $filtros);
        RangoFechas::aplicar($devoluciones, 'dv.fecha_devolucion', $filtros);
        RangoFechas::aplicar($devolucionesAntiguas, 'pd.fecha_devolucion', $filtros);
        if ($equipoId !== null) {
            foreach ([$prestamos, $devoluciones, $devolucionesAntiguas] as $evento) {
                $evento->where('pd.equipo_id', $equipoId)->whereNull('pd.herramienta_id');
            }

            return $prestamos->unionAll($devoluciones)->unionAll($devolucionesAntiguas);
        }

        if ($herramientaId !== null) {
            $inventario->where('d.tipo_item', 'herramienta')->where('d.item_id', $herramientaId);
            foreach ([$prestamos, $devoluciones, $devolucionesAntiguas] as $evento) {
                $evento->where('pd.herramienta_id', $herramientaId);
            }
        }

        $inventario->unionAll($prestamos)->unionAll($devoluciones);
        if ($herramientaId === null) {
            $recargas = $this->refillEvents();
            RangoFechas::aplicar($recargas, 'r.created_at', $filtros);
            $inventario->unionAll($recargas);
        }

        return $inventario->unionAll($devolucionesAntiguas);
    }
}
