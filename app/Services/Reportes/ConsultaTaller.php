<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use App\Models\IngresoTaller;
use App\Models\ServicioTaller;
use App\Services\Compartido\RangoFechas;
use App\Services\Taller\Diagnostico\DiagnosticosTallerTable;
use App\Services\Taller\Ingresos\IngresosTallerTable;
use App\Services\Taller\Servicio\ServiciosTallerTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ConsultaTaller
{
    public function __construct(private string $clave) {}

    /** @return array<string,string> */
    public function opciones(string $columna): array
    {
        return $this->base([])->whereNotNull($columna)->where($columna, '<>', '')
            ->distinct()->orderBy($columna)->pluck($columna, $columna)->all();
    }

    /** @return array<string,string> */
    public function equipos(): array
    {
        $equipos = [];
        $registros = DB::table('ingresos_taller as i')
            ->leftJoin('equipos_taller as et', 'et.id', '=', 'i.equipo_taller_id')
            ->whereNotNull('i.folio')
            ->selectRaw('COALESCE(i.equipo_id, et.equipo_id) as inventario_id, i.equipo_taller_id, i.tipo_equipo, i.numero_inventario, i.modelo')
            ->orderByDesc('i.fecha_ingreso')->orderByDesc('i.id')->cursor();
        foreach ($registros as $registro) {
            if (! $registro->inventario_id && ! $registro->equipo_taller_id) {
                continue;
            }
            $clave = $registro->inventario_id ? 'inventario:'.$registro->inventario_id : 'taller:'.$registro->equipo_taller_id;
            $equipos[$clave] ??= implode(' · ', array_filter([$registro->tipo_equipo, $registro->modelo, $registro->numero_inventario, ucfirst($clave)]));
        }

        return $equipos;
    }

    /** @param array<string,string> $filtros */
    public function query(array $filtros): Builder
    {
        $consulta = $this->base($filtros);
        foreach (['departamento', 'tipo', 'tecnico'] as $campo) {
            if (isset($filtros[$campo])) {
                $consulta->where($campo, $filtros[$campo]);
            }
        }
        RangoFechas::aplicar($consulta, 'fecha', $filtros);
        $grupo = match ($this->clave) {
            'taller.tecnicos' => 'tecnico',
            'departamentos.atenciones' => 'departamento',
            default => null,
        };
        if ($grupo) {
            $consulta->select('datos.*')->selectRaw("COUNT(*) OVER (PARTITION BY $grupo) as cantidad")->orderBy($grupo);
        }

        return $consulta->orderByDesc('fecha')->orderByDesc('id');
    }

    /** @param array<string,string> $filtros */
    private function base(array $filtros): Builder
    {
        $origen = match ($this->clave) {
            'taller.ingresos','taller.pendientes' => $this->ingresos($filtros),
            'taller.servicios' => $this->servicios($filtros),
            'taller.diagnosticos' => DB::table('diagnosticos_taller as d')->join('servicios_taller as s', 's.id', '=', 'd.servicio_id')
                ->select('d.id', 'd.id as diagnostico', 'd.fecha', 'd.departamento', 'd.tipo_aparato as tipo', 'd.marca', 'd.modelo',
                    'd.numero_inventario as inventario', 'd.tecnico_asignado as tecnico', 'd.descripcion_fallo as resultado')
                ->selectRaw('COALESCE(s.consecutivo, s.id) as servicio'),
            default => $this->atenciones($filtros),
        };

        return DB::query()->fromSub($origen, 'datos');
    }

    /** @param array<string,string> $filtros */
    private function ingresos(array $filtros): Builder
    {
        $estados = array_intersect_key($filtros, array_flip(['filtroEstado', 'estadoAtencion', 'etapaAtencion']));
        if ($this->clave === 'taller.pendientes') {
            $estados['estadoAtencion'] = 'en_proceso';
        }

        return app(IngresosTallerTable::class)->query($estados, true)->reorder()
            ->addSelect('ingresos_taller.tecnico_nombre as tecnico', 'ingresos_taller.entregado_por', 'ingresos_taller.modelo',
                'ingresos_taller.motivo as falla', 'ingresos_taller.fecha_ingreso as fecha', 'ingresos_taller.tipo_equipo as tipo',
                'ingresos_taller.numero_inventario as inventario', 'ingresos_taller.departamento_nombre as departamento')->toBase();
    }

    /** @param array<string,string> $filtros */
    private function servicios(array $filtros): Builder
    {
        $consulta = DB::table('servicios_taller as s')->leftJoin('ingresos_taller as i', 'i.id', '=', 's.ingreso_id')
            ->select('s.id', 'i.folio', 's.departamento', 's.usuario', 's.tipo_aparato as tipo', 's.marca', 's.modelo',
                's.numero_inventario as inventario', 's.falla_reportada as falla', 's.trabajo_realizado as trabajo',
                's.tecnico_asignado as tecnico', 's.entrega_en as fecha', 's.recepcion_en as recepcion')
            ->selectRaw('COALESCE(s.consecutivo, s.id) as servicio');
        if (isset($filtros['vinculo'])) {
            $consulta->whereNull('s.ingreso_id', 'and', $filtros['vinculo'] === 'con');
        }

        return $consulta;
    }

    /** @param array<string,string> $filtros */
    private function atenciones(array $filtros): Builder
    {
        $casos = app(ServiciosTallerTable::class)->query([])->reorder();
        $consulta = DB::query()->fromSub($casos, 'c')
            ->leftJoin('ingresos_taller as i', 'i.id', '=', 'c.ingreso_id')
            ->leftJoin('servicios_taller as s', 's.id', '=', 'c.servicio_id')
            ->leftJoin('diagnosticos_taller as d', 'd.servicio_id', '=', 's.id')
            ->selectRaw('COALESCE(i.id, -s.id) as id, COALESCE(i.fecha_ingreso,s.entrega_en) as fecha,
                COALESCE(i.departamento_nombre,s.departamento) as departamento, COALESCE(s.tecnico_asignado,i.tecnico_nombre) as tecnico,
                COALESCE(i.tipo_equipo,s.tipo_aparato) as tipo, COALESCE(i.marca,s.marca) as marca, COALESCE(i.modelo,s.modelo) as modelo,
                COALESCE(i.numero_inventario,s.numero_inventario) as inventario, COALESCE(s.falla_reportada,i.motivo) as falla')
            ->addSelect('i.folio', 's.entrega_en as entrega', 's.trabajo_realizado as trabajo',
                'd.id as diagnostico', 'd.fecha as fecha_diagnostico', 'd.descripcion_fallo as resultado')
            ->selectRaw('COALESCE(s.consecutivo, s.id) as servicio');
        if ($this->clave === 'taller.historial') {
            [$tipo,$id] = explode(':', $filtros['equipo']);
            $consulta->whereNotNull('i.folio')->leftJoin('equipos_taller as et', 'et.id', '=', 'i.equipo_taller_id');
            if ($tipo === 'inventario') {
                $consulta->whereRaw('COALESCE(i.equipo_id,et.equipo_id) = ?', [(int) $id]);
            } else {
                $consulta->where('i.equipo_taller_id', (int) $id)->whereNull('i.equipo_id')->whereNull('et.equipo_id');
            }
        }

        return $consulta;
    }

    /** @return array<string,string|int|null> */
    public function fila(stdClass $registro): array
    {
        $fila = (array) $registro;
        if (isset($fila['etapa_atencion'])) {
            $ingreso = (new IngresoTaller)->newFromBuilder($fila);
            $fila['documento'] = $ingreso->estado();
            $fila['etapa'] = IngresosTallerTable::etapaAtencion($ingreso);
            $fila['folio'] ??= 'Borrador #'.$registro->id;
        }
        if (isset($fila['servicio'])) {
            $fila['servicio'] = ServicioTaller::formatearFolio((int) $fila['servicio']);
        }
        if ($this->clave === 'taller.servicios') {
            $fila['estado'] = ServiciosTallerTable::ESTADOS['completado'];
            $fila['folio'] ??= 'Sin ingreso';
        } elseif ($this->clave === 'taller.diagnosticos') {
            $fila['estado'] = DiagnosticosTallerTable::STATES['registrado'];
        }
        foreach (['fecha', 'entrega', 'recepcion', 'fecha_diagnostico'] as $campo) {
            if (isset($fila[$campo])) {
                $soloDia = $campo === 'fecha_diagnostico' || $this->clave === 'taller.diagnosticos';
                $fila[$campo] = Carbon::parse($fila[$campo])->format($soloDia ? 'd/m/Y' : 'd/m/Y H:i');
            }
        }

        return $fila;
    }
}
