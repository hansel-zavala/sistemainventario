<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use App\Models\PrestamoDetalle;
use App\Models\RecargaTintaDetalle;
use App\Services\HistorialMovimientosTable;
use App\Services\PrestamosTable;
use App\Services\RecargasTable;
use App\Services\SalidasTable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ConsultaMovimiento
{
    /** @param array<string, string> $filtros */
    public function __construct(private string $clave, private array $filtros) {}

    public function query(): Builder|EloquentBuilder
    {
        return match ($this->clave) {
            'movimientos.entradas', 'movimientos.salidas' => $this->inventario(),
            'movimientos.prestamos' => $this->prestamos(),
            'movimientos.devoluciones' => $this->devoluciones(),
            'movimientos.recargas' => $this->recargas(),
            'movimientos.historial' => $this->historial(),
        };
    }

    /** @return array<string, int> */
    public function totales(): array
    {
        $columna = match ($this->clave) {
            'movimientos.entradas', 'movimientos.salidas' => 'm.id',
            'movimientos.prestamos' => 'p.id',
            'movimientos.recargas' => 'r.id',
            default => null,
        };

        return $columna === null ? [] : ['Operaciones' => $this->query()->distinct()->count($columna)];
    }

    private function inventario(): Builder
    {
        $tipo = $this->clave === 'movimientos.entradas' ? 'entrada' : 'salida';
        $consulta = app(HistorialMovimientosTable::class)->inventoryEvents()
            ->leftJoin('users as u', 'u.id', '=', 'm.registrado_por')
            ->leftJoin('unidades_medida as um', 'um.id', '=', DB::raw('COALESCE(h.unidad_medida_id, i.unidad_medida_id)'))
            ->addSelect('u.name as responsable', 'um.nombre_singular as medida')
            ->where('m.tipo', $tipo);
        foreach (['desde' => '>=', 'hasta' => '<='] as $campo => $operador) {
            if (isset($this->filtros[$campo])) {
                $consulta->whereDate('m.fecha_movimiento', $operador, $this->filtros[$campo]);
            }
        }
        if (isset($this->filtros['usuario'])) {
            $consulta->where('m.registrado_por', $this->filtros['usuario']);
        }
        if (isset($this->filtros['departamento'])) {
            if ($this->filtros['departamento'] === SalidasTable::NO_DESTINATION) {
                $consulta->whereNull('m.departamento_destino_id');
            } else {
                $consulta->where('m.departamento_destino_id', $this->filtros['departamento']);
            }
        }
        if (isset($this->filtros['tipoArticulo'])) {
            $consulta->where('d.tipo_item', $this->filtros['tipoArticulo']);
        }
        if (isset($this->filtros['articulo'])) {
            [$tipoItem, $id] = explode(':', $this->filtros['articulo']);
            $consulta->where('d.tipo_item', $tipoItem)->where('d.item_id', $id);
        }

        return $consulta->orderByDesc('m.fecha_movimiento')->orderByDesc('m.id')->orderBy('d.id');
    }

    /** @return EloquentBuilder<PrestamoDetalle> */
    private function prestamos(): EloquentBuilder
    {
        $estado = $this->filtros['estado'] ?? '';
        $prestamos = app(PrestamosTable::class)->query([
            'desde' => $this->filtros['desde'] ?? '', 'hasta' => $this->filtros['hasta'] ?? '',
            'destino' => $this->filtros['departamento'] ?? '', 'filtroEstado' => $estado === 'parcial' ? 'activo' : $estado,
        ])->reorder()->select('id', 'fecha_prestamo', 'registrado_por', 'departamento_destino_id');
        if ($estado === 'parcial') {
            $prestamos->whereHas('detalles', static fn (EloquentBuilder $detalle) => $detalle->conDevolucion());
        }
        $consulta = PrestamoDetalle::query()->select('prestamo_detalles.*')
            ->joinSub($prestamos, 'p', 'p.id', '=', 'prestamo_detalles.prestamo_id')
            ->with(['prestamo.usuario:id,name', 'prestamo.departamentoDestino:id,nombre', 'equipo.tipoEquipo', 'equipo.marca', 'herramienta.unidadMedida']);
        $tipo = $this->filtros['tipoArticulo'] ?? '';
        if ($tipo === 'equipo') {
            $consulta->whereNotNull('equipo_id');
        } elseif ($tipo !== '') {
            $consulta->whereHas('herramienta', static fn (EloquentBuilder $q) => $q->where('tipo_control', $tipo === 'herramienta_individual' ? 'individual' : 'cantidad'));
        }
        if (isset($this->filtros['articulo'])) {
            [$activo, $id] = explode(':', $this->filtros['articulo']);
            $consulta->where($activo === 'equipo' ? 'equipo_id' : 'herramienta_id', $id);
        }
        if (isset($this->filtros['usuario'])) {
            $consulta->where('p.registrado_por', $this->filtros['usuario']);
        }
        $consulta->orderByDesc('p.fecha_prestamo')->orderByDesc('p.id')->orderBy('prestamo_detalles.id');

        return $consulta;
    }

    /** @return EloquentBuilder<RecargaTintaDetalle> */
    private function recargas(): EloquentBuilder
    {
        $recargas = app(RecargasTable::class)->query([
            'desde' => $this->filtros['desde'] ?? '', 'hasta' => $this->filtros['hasta'] ?? '',
            'filtroEquipo' => $this->filtros['impresora'] ?? '', 'filtroUsuario' => $this->filtros['usuario'] ?? '',
        ])->reorder()->select('id', 'equipo_id', 'created_at');
        $consulta = RecargaTintaDetalle::query()->select('recarga_tinta_detalles.*')
            ->joinSub($recargas, 'r', 'r.id', '=', 'recarga_tinta_detalles.recarga_tinta_id')
            ->with(['tinta:id,nombre,color', 'recarga.usuario:id,name', 'recarga.equipo.marca', 'recarga.equipo.departamento']);
        if (isset($this->filtros['departamento'])) {
            $consulta->whereHas('recarga.equipo', fn (EloquentBuilder $q) => $q->where('departamento_id', $this->filtros['departamento']));
        }
        if (isset($this->filtros['tinta'])) {
            $consulta->whereHas('tinta', fn (EloquentBuilder $q) => $q->where('nombre', $this->filtros['tinta']));
        }
        if (isset($this->filtros['color'])) {
            $consulta->whereHas('tinta', fn (EloquentBuilder $q) => $q->where('color', $this->filtros['color']));
        }
        $consulta->orderByDesc('r.created_at')->orderByDesc('r.id')->orderBy('recarga_tinta_detalles.id');

        return $consulta;
    }

    private function historial(): Builder
    {
        $consulta = app(HistorialMovimientosTable::class)->query([
            'desde' => $this->filtros['desde'] ?? '', 'hasta' => $this->filtros['hasta'] ?? '',
            'filtroTipo' => $this->clave === 'movimientos.devoluciones' ? 'devolucion' : ($this->filtros['movimiento'] ?? ''),
            'filtroArticuloTipo' => $this->filtros['tipoArticulo'] ?? '', 'filtroResponsable' => $this->filtros['usuario'] ?? '',
        ]);
        if ($this->clave === 'movimientos.historial') {
            $consulta->whereIn('eventos.tipo', array_keys(OpcionesMovimiento::tiposHistorial()));
        }

        return $consulta
            ->leftJoin('herramientas as h', static fn (JoinClause $join) => $join->on('h.id', '=', 'eventos.item_id')->where('eventos.tipo_item', 'herramienta'))
            ->leftJoin('insumos as i', static fn (JoinClause $join) => $join->on('i.id', '=', 'eventos.item_id')->where('eventos.tipo_item', 'insumo'))
            ->leftJoin('unidades_medida as um', 'um.id', '=', DB::raw('COALESCE(h.unidad_medida_id, i.unidad_medida_id)'))
            ->addSelect('um.nombre_singular as medida');
    }

    private function devoluciones(): Builder
    {
        $consulta = $this->historial()
            ->join('prestamos as p', 'p.id', '=', 'eventos.referencia_id')
            ->leftJoin('departamentos as dep', 'dep.id', '=', 'p.departamento_destino_id')
            ->leftJoin('prestamo_devoluciones as dv', static fn (JoinClause $join) => $join
                ->on('dv.id', '=', 'eventos.origen_id')->where('eventos.fuente', 'devoluciones'))
            ->join('prestamo_detalles as pd', 'pd.id', '=', DB::raw('COALESCE(dv.prestamo_detalle_id, eventos.origen_id)'))
            ->addSelect('dep.nombre as destino', 'pd.cantidad_prestada', 'pd.cantidad_devuelta');
        if (isset($this->filtros['prestamo'])) {
            $consulta->where('p.id', $this->filtros['prestamo']);
        }
        if (isset($this->filtros['departamento'])) {
            $consulta->where('p.departamento_destino_id', $this->filtros['departamento']);
        }

        return $consulta;
    }

    /** @return array<string, string|float|null> */
    public function fila(PrestamoDetalle|RecargaTintaDetalle|stdClass $registro): array
    {
        if ($registro instanceof PrestamoDetalle) {
            $prestamo = $registro->prestamo;
            $entregado = ! in_array($prestamo->estado, ['pendiente_firma', 'cancelado'], true);

            return [
                'prestamo' => (string) $prestamo->id, 'fecha' => $prestamo->fecha_prestamo->format('d/m/Y H:i'),
                'destino' => $prestamo->departamentoDestino?->nombre, 'receptor' => $prestamo->persona_recibe,
                ...PrestamosTable::asset($registro), 'unidad' => $registro->equipo_id ? 'Unidad' : $registro->herramienta?->unidadMedida?->nombre_singular,
                'prestado' => $entregado ? (float) $registro->cantidad_prestada : 0.0,
                'devuelto' => (float) $registro->cantidad_devuelta, 'pendiente' => $entregado ? $registro->cantidad_pendiente : 0.0,
                'estado' => $prestamo->esta_vencido ? 'Vencido' : ucfirst(str_replace('_', ' ', $prestamo->estado)),
                'estado_detalle' => $prestamo->estado === 'pendiente_firma' ? 'Reservado' : ucfirst($registro->estado),
                'usuario' => $prestamo->usuario?->name,
            ];
        }
        if ($registro instanceof RecargaTintaDetalle) {
            $recarga = $registro->recarga;
            $equipo = $recarga->equipo;

            return [
                'recarga' => (string) $recarga->id, 'fecha' => $recarga->created_at->format('d/m/Y H:i'),
                'impresora' => trim(($equipo?->marca?->nombre ?? '').' '.$equipo?->modelo), 'inventario' => $equipo?->numero_inventario,
                'departamento' => $equipo?->departamento?->nombre, 'tinta' => $registro->tinta?->nombre, 'color' => $registro->tinta?->color,
                'consumo' => (float) $registro->porcentaje_agregado, 'nivel_anterior' => (float) $registro->porcentaje_antes,
                'nivel_posterior' => (float) $registro->porcentaje_despues, 'usuario' => $recarga->usuario?->name,
            ];
        }

        $datos = [
            'fecha' => Carbon::parse($registro->fecha)->format('d/m/Y H:i'), 'articulo' => $registro->articulo,
            'tipo' => HistorialMovimientosTable::ITEMS[$registro->tipo_item] ?? $registro->tipo_item,
            'unidad' => in_array($registro->tipo_item, ['insumo', 'herramienta'], true) ? $registro->medida : ($registro->unidad ?: null),
            'usuario' => $registro->responsable, 'observaciones' => $registro->observaciones,
        ];
        if ($this->clave === 'movimientos.devoluciones') {
            return [
                ...$datos, 'prestamo' => (string) $registro->referencia_id, 'destino' => $registro->destino,
                'devuelto' => (float) $registro->cantidad, 'pendiente' => max(0.0, round($registro->cantidad_prestada - $registro->cantidad_devuelta, 2)),
            ];
        }

        $saldos = [
            'anterior' => $registro->anterior === null ? null : (float) $registro->anterior,
            'posterior' => $registro->posterior === null ? null : (float) $registro->posterior,
            'cantidad' => $registro->cantidad === null ? null : (float) $registro->cantidad,
        ];
        if ($this->clave === 'movimientos.historial') {
            return [
                ...$saldos, 'fecha' => $datos['fecha'], 'articulo' => $datos['articulo'], 'tipo_item' => $datos['tipo'], 'unidad' => $datos['unidad'],
                'tipo' => HistorialMovimientosTable::TYPES[$registro->tipo], 'responsable' => $datos['usuario'],
                'referencia' => ($registro->tipo === 'devolucion' ? 'Préstamo' : HistorialMovimientosTable::TYPES[$registro->tipo]).' #'.$registro->referencia_id,
                'detalle' => $registro->detalle,
            ];
        }

        return [
            ...$datos, ...$saldos, $registro->tipo => (string) $registro->referencia_id,
            'destino' => $registro->departamento ?? 'Sin destino', 'receptor' => $registro->receptor, 'motivo' => $registro->motivo,
        ];
    }
}
