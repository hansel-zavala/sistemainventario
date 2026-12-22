<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use App\Models\Departamento;
use App\Models\Equipo;
use App\Models\PrestamoDetalle;
use App\Models\TipoEquipo;
use App\Models\User;
use App\Services\Movimientos\Prestamos\PrestamosTable;
use App\Services\Movimientos\Salidas\SalidasTable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ReporteDepartamento extends Reporte implements ReporteExportable
{
    /** @return array<string, string> */
    public static function titulos(): array
    {
        return self::titulosPorClave(self::definiciones(), 'departamentos.');
    }

    /** @return array<string, array{0: string, ...}> */
    private static function definiciones(): array
    {
        return [
            'equipos' => ['Equipos por departamento', 'Consulta cantidades por tipo y disponibilidad. La procedencia registrada puede diferir de la ubicación física.', 'inventario.equipos', [
                'departamento' => 'Procedencia', 'tipo' => 'Tipo de equipo', 'cantidad' => 'Equipos', 'disponibles' => 'Disponibles', 'reservados' => 'Reservados', 'prestados' => 'Prestados', 'inactivos' => 'Inactivos']],
            'insumos' => ['Consumo de insumos por departamento', 'Consulta las entregas con destino registrado por artículo y unidad de medida.', 'movimientos.salidas', [
                'departamento' => 'Departamento', 'articulo' => 'Insumo', 'cantidad' => 'Cantidad entregada', 'unidad' => 'Unidad actual', 'salidas' => 'N.º de salidas']],
            'prestamos' => ['Préstamos por departamento', 'Revisa los préstamos realizados y el saldo actual de cada artículo. Excluye cancelados y pendientes de firma.', 'movimientos.prestamos', [
                'destino' => 'Departamento', 'operaciones' => 'Préstamos del departamento', 'prestamo' => 'N.º de préstamo', 'fecha' => 'Fecha', 'receptor' => 'Responsable', 'codigo' => 'Código',
                'articulo' => 'Artículo', 'unidad' => 'Unidad actual', 'prestado' => 'Prestado', 'devuelto' => 'Devuelto', 'pendiente' => 'Pendiente', 'estado' => 'Estado']],
            'tinta' => ['Consumo de tinta por departamento', 'Agrupa las recargas según la procedencia actual de la impresora. El consumo se expresa en botellas equivalentes.', 'inventario.recargas', [
                'departamento' => 'Procedencia actual', 'tinta' => 'Referencia de tinta', 'color' => 'Color', 'recargas' => 'Recargas', 'botellas' => 'Botellas consumidas']],
        ];
    }

    /** @return list<self> */
    public static function catalogo(User $usuario): array
    {
        $definiciones = self::definiciones();
        $reportes = [];
        foreach ($definiciones as $clave => [$nombre,$descripcion,$origen,$columnas]) {
            $reportes[] = new self('departamentos.'.$clave, $nombre, $descripcion, 'departamentos', 'building', [$origen.'.ver'], $columnas,
                palabrasClave: array_values($columnas), formatos: self::formatosAutorizados($usuario, [$origen]), historico: $clave !== 'equipos',
                dependencias: ['impresora' => ['tinta', 'color'], 'tinta' => ['color']]);
        }

        return $reportes;
    }

    public function filtros(array $seleccion): array
    {
        $campo = static fn (string $etiqueta, array $opciones): array => compact('etiqueta', 'opciones');
        if ($this->clave === 'departamentos.equipos') {
            return [
                'departamento' => $campo('Procedencia', Departamento::whereIn('id', Equipo::select('departamento_id'))->orderBy('nombre')->pluck('nombre', 'id')->all()),
                'tipo' => $campo('Tipo de equipo', TipoEquipo::whereIn('id', Equipo::select('tipo_equipo_id'))->orderBy('nombre')->pluck('nombre', 'id')->all()),
            ];
        }
        $opciones = new OpcionesMovimiento(match ($this->clave) {
            'departamentos.insumos' => 'movimientos.salidas',
            'departamentos.prestamos' => 'movimientos.prestamos',
            'departamentos.tinta' => 'departamentos.tinta',
        });
        $departamentos = $opciones->departamentos();
        unset($departamentos[SalidasTable::NO_DESTINATION]);
        $impresora = $seleccion['impresora'] ?? '';

        return ['departamento' => $campo($this->clave === 'departamentos.tinta' ? 'Procedencia actual' : 'Departamento de destino', $departamentos),
            ...match ($this->clave) {
                'departamentos.insumos' => ['articulo' => $campo('Insumo', $opciones->articulos('insumo'))],
                'departamentos.prestamos' => ['estado' => $campo('Estado del préstamo', array_diff_key(PrestamosTable::STATES, ['cancelado' => true, 'pendiente_firma' => true]))],
                'departamentos.tinta' => [
                    'impresora' => $campo('Impresora', $opciones->impresoras()),
                    'tinta' => $campo('Referencia de tinta', $opciones->tintas($impresora)),
                    'color' => $campo('Color', $opciones->colores($impresora, $seleccion['tinta'] ?? '')),
                ],
            }];
    }

    /** @param array<string,string> $filtros */
    private function query(array $filtros): Builder|EloquentBuilder
    {
        return match ($this->clave) {
            'departamentos.equipos' => DB::query()->fromSub(ConsultaInventario::equipos($filtros)->reorder(), 'e')
                ->leftJoin('departamentos as dep', 'dep.id', '=', 'e.departamento_id')
                ->leftJoin('tipos_equipo as t', 't.id', '=', 'e.tipo_equipo_id')
                ->select('dep.nombre as departamento', 't.nombre as tipo')
                ->selectRaw('COUNT(*) as cantidad,
                    SUM(CASE WHEN e.activo AND NOT e.esta_prestado THEN 1 ELSE 0 END) as disponibles,
                    SUM(CASE WHEN e.activo AND e.reservado THEN 1 ELSE 0 END) as reservados,
                    SUM(CASE WHEN e.activo AND e.esta_prestado AND NOT e.reservado THEN 1 ELSE 0 END) as prestados,
                    SUM(CASE WHEN NOT e.activo THEN 1 ELSE 0 END) as inactivos')
                ->groupBy('dep.id', 'dep.nombre', 't.id', 't.nombre')->orderBy('dep.nombre')->orderBy('t.nombre')->orderBy('dep.id')->orderBy('t.id'),
            'departamentos.insumos' => (new ConsultaMovimiento('movimientos.salidas', [...$filtros, 'tipoArticulo' => 'insumo']))->query()
                ->reorder()->whereNotNull('dep.id')->select('dep.nombre as departamento', 'i.nombre as articulo', 'um.nombre_singular as unidad')
                ->selectRaw('SUM(d.cantidad) as cantidad, COUNT(DISTINCT m.id) as salidas')
                ->groupBy('dep.id', 'dep.nombre', 'd.item_id', 'i.nombre', 'um.id', 'um.nombre_singular')
                ->orderBy('dep.nombre')->orderBy('i.nombre')->orderBy('dep.id')->orderBy('d.item_id'),
            'departamentos.prestamos' => $this->prestamos($filtros),
            'departamentos.tinta' => (new ConsultaMovimiento('movimientos.recargas', $filtros))->query()->toBase()->reorder()
                ->whereIn('r.equipo_id', OpcionesMovimiento::impresorasConDepartamento()->select('id'))
                ->join('equipos as e', 'e.id', '=', 'r.equipo_id')->join('departamentos as dep', 'dep.id', '=', 'e.departamento_id')
                ->join('tintas as t', 't.id', '=', 'recarga_tinta_detalles.tinta_id')
                ->select('dep.nombre as departamento', 't.nombre as tinta', 't.color')
                ->selectRaw('COUNT(DISTINCT r.id) as recargas, SUM(recarga_tinta_detalles.porcentaje_agregado) / 100.0 as botellas')
                ->groupBy('dep.id', 'dep.nombre', 't.nombre', 't.color')->orderBy('dep.nombre')->orderBy('dep.id')->orderBy('t.nombre')->orderBy('t.color'),
        };
    }

    /** @param array<string,string> $filtros */
    private function prestamos(array $filtros): EloquentBuilder
    {
        $detalles = (new ConsultaMovimiento('movimientos.prestamos', $filtros))->query()->reorder()
            ->whereNotNull('p.departamento_destino_id')
            ->whereHas('prestamo', static fn (EloquentBuilder $prestamo) => $prestamo->whereIn('estado', ['activo', 'completado']));
        $totales = (clone $detalles)->select('p.departamento_destino_id')->selectRaw('COUNT(DISTINCT p.id) as operaciones')
            ->groupBy('p.departamento_destino_id');

        return $detalles->joinSub($totales, 'totales', 'totales.departamento_destino_id', '=', 'p.departamento_destino_id')
            ->addSelect('totales.operaciones')->orderBy('p.departamento_destino_id')->orderByDesc('p.fecha_prestamo')->orderByDesc('p.id')->orderBy('prestamo_detalles.id');
    }

    /** @return array<string,string|int|float|null> */
    private function fila(PrestamoDetalle|stdClass $registro): array
    {
        if ($registro instanceof PrestamoDetalle) {
            return ['operaciones' => (int) $registro->operaciones, ...(new ConsultaMovimiento('movimientos.prestamos', []))->fila($registro)];
        }
        $fila = (array) $registro;
        foreach (['cantidad', 'disponibles', 'reservados', 'prestados', 'inactivos', 'botellas'] as $campo) {
            if (isset($fila[$campo])) {
                $fila[$campo] = $campo === 'botellas' || ($campo === 'cantidad' && $this->clave === 'departamentos.insumos')
                    ? (float) $fila[$campo] : (int) $fila[$campo];
            }
        }

        return $fila;
    }

    public function vistaPrevia(array $filtros): LengthAwarePaginator
    {
        return $this->query($filtros)->paginate(15)->through($this->fila(...));
    }

    public function filas(array $filtros): iterable
    {
        return $this->query($filtros)->lazy(500)->map($this->fila(...));
    }
}
