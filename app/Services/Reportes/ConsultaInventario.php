<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use App\Models\Equipo;
use App\Models\Herramienta;
use App\Models\Insumo;
use App\Models\PrestamoDetalle;
use App\Models\Tinta;
use App\Services\Inventario\EquiposTecnologicos\EquiposTable;
use App\Services\Inventario\Herramientas\HerramientasTable;
use App\Services\Inventario\Insumos\InsumosTable;
use App\Services\Inventario\Tintas\TintasTable;
use App\Services\Movimientos\Prestamos\PrestamosTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class ConsultaInventario
{
    /** @param array<string, string> $filtros */
    public function __construct(private ReporteInventario $reporte, private array $filtros) {}

    public function pagina(): LengthAwarePaginator
    {
        $pagina = LengthAwarePaginator::resolveCurrentPage();
        $limite = 15;
        $saltar = ($pagina - 1) * $limite;
        $total = 0;
        $filas = [];
        foreach ($this->consultas() as $tipo => $consulta) {
            $cantidad = $consulta->count();
            $total += $cantidad;
            if ($saltar < $cantidad && count($filas) < $limite) {
                foreach ($consulta->offset($saltar)->limit($limite - count($filas))->get() as $registro) {
                    $filas[] = $this->fila($tipo, $registro);
                }
            }
            $saltar = max(0, $saltar - $cantidad);
        }

        return new LengthAwarePaginator($filas, $total, $limite, $pagina);
    }

    /** @return iterable<array<string, string|int|float|null>> */
    public function filas(): iterable
    {
        foreach ($this->consultas() as $tipo => $consulta) {
            foreach ($consulta->lazy(500) as $registro) {
                yield $this->fila($tipo, $registro);
            }
        }
    }

    /** @return iterable<string, Builder> */
    private function consultas(): iterable
    {
        $tipos = $this->reporte->articulos();
        if (isset($this->filtros['articulo'])) {
            $tipos = array_intersect_key($tipos, [$this->filtros['articulo'] => true]);
        }

        if ($this->reporte->clave === 'inventario.prestados') {
            $consulta = PrestamoDetalle::query()->with(['prestamo.departamentoDestino', 'equipo.tipoEquipo', 'equipo.marca', 'herramienta.unidadMedida']);
            self::limitarPrestados($consulta, $tipos);
            $consulta->whereHas('prestamo', function (Builder $prestamo): void {
                $prestamo->where('estado', 'activo');
                if (isset($this->filtros['departamento'])) {
                    $prestamo->where('departamento_destino_id', $this->filtros['departamento']);
                }
            });
            yield 'prestados' => $consulta->orderByDesc('prestamo_id')->orderBy('id');

            return;
        }

        foreach ($tipos as $tipo => $nombre) {
            yield $tipo => match ($this->reporte->clave) {
                'inventario.inactivos' => (match ($tipo) {
                    'equipos' => Equipo::with(['tipoEquipo', 'marca']),
                    'herramientas' => Herramienta::query(),
                    'insumos' => Insumo::query(),
                    'tintas' => Tinta::query(),
                })->where('activo', false)->orderBy('id'),
                'inventario.existencias-bajas' => self::existenciasBajas($tipo),
                'inventario.equipos' => self::equipos($this->filtros),
                'inventario.herramientas' => self::herramientas($this->filtros),
                'inventario.insumos' => $this->insumos(),
                'inventario.tintas' => $this->tintas(),
            };
        }
    }

    /** @param array<string, string> $tipos */
    public static function limitarPrestados(Builder $consulta, array $tipos): void
    {
        abort_unless(isset($tipos['equipos']) || isset($tipos['herramientas']), 403);
        $consulta->where('estado', 'prestado')->whereColumn('cantidad_prestada', '>', 'cantidad_devuelta');
        $consulta->where(function (Builder $detalle) use ($tipos): void {
            if (isset($tipos['equipos'])) {
                $detalle->whereNotNull('equipo_id');
            }
            if (isset($tipos['herramientas'])) {
                $detalle->orWhere(static fn (Builder $herramienta) => $herramienta->whereNull('equipo_id')->whereNotNull('herramienta_id'));
            }
        });
    }

    /** @param  'herramientas'|'insumos'|'tintas'  $tipo */
    public static function existenciasBajas(string $tipo): Builder
    {
        $consulta = match ($tipo) {
            'herramientas' => Herramienta::with('unidadMedida')->where('tipo_control', 'cantidad'),
            'insumos' => Insumo::with('unidadMedida'),
            'tintas' => Tinta::query(),
        };
        $consulta->where('activo', true)->orderBy('nombre')->orderBy('id');
        if ($tipo === 'tintas') {
            $consulta->whereRaw('botellas_completas * 100 + porcentaje_botella_abierta <= stock_minimo_botellas * 100');
        } else {
            $consulta->whereColumn('cantidad_actual', '<=', 'stock_minimo');
        }

        return $consulta;
    }

    /**
     * @param  array<string, string>  $filtros
     * @return Builder<Equipo>
     */
    public static function equipos(array $filtros): Builder
    {
        $disponibilidad = $filtros['disponibilidad'] ?? '';
        $consulta = app(EquiposTable::class)->query([...$filtros, 'estado' => $disponibilidad === 'disponible' ? 'disponible' : '']);
        $reserva = static fn (Builder $detalle) => $detalle->where('estado', 'prestado')
            ->whereHas('prestamo', static fn (Builder $prestamo) => $prestamo->where('estado', 'pendiente_firma'));
        $consulta->withExists(['prestamos as reservado' => $reserva]);
        if (isset($filtros['estado'])) {
            $consulta->where('activo', $filtros['estado'] === 'activo');
        }
        if ($disponibilidad === 'reservado') {
            $consulta->where('activo', true)->whereHas('prestamos', $reserva);
        } elseif ($disponibilidad === 'prestado') {
            $consulta->where('activo', true)->whereHas('prestamos', static fn (Builder $detalle) => $detalle->where('estado', 'prestado')
                ->whereHas('prestamo', static fn (Builder $prestamo) => $prestamo->where('estado', 'activo')));
        }

        return $consulta;
    }

    /**
     * @param  array<string, string>  $filtros
     * @return Builder<Herramienta>
     */
    public static function herramientas(array $filtros): Builder
    {
        $consulta = app(HerramientasTable::class)->query(['filtroTipo' => $filtros['control'] ?? '', 'filtroEstado' => $filtros['estado'] ?? '']);
        $pendientes = PrestamoDetalle::query()->selectRaw('COALESCE(SUM(cantidad_prestada - cantidad_devuelta), 0)')
            ->whereColumn('herramienta_id', 'herramientas.id')->where('estado', 'prestado');
        $consulta->selectSub((clone $pendientes)->whereHas('prestamo', static fn (Builder $prestamo) => $prestamo->where('estado', 'pendiente_firma')), 'reservada');
        if (isset($filtros['categoria'])) {
            $consulta->where('categoria_id', $filtros['categoria']);
        }
        if (isset($filtros['disponibilidad'])) {
            $consulta->where('activo', true)->where('cantidad_actual', $filtros['disponibilidad'] === 'disponible' ? '>' : '<=', $pendientes);
        }

        return $consulta;
    }

    private function insumos(): Builder
    {
        $consulta = app(InsumosTable::class)->query(['filtroEstado' => $this->filtros['estado'] ?? '']);
        if (isset($this->filtros['categoria'])) {
            $consulta->where('categoria_id', $this->filtros['categoria']);
        }
        if (isset($this->filtros['unidad'])) {
            $consulta->where('unidad_medida_id', $this->filtros['unidad']);
        }
        if (isset($this->filtros['nivel'])) {
            $consulta->whereColumn('cantidad_actual', $this->filtros['nivel'] === 'bajo' ? '<=' : '>', 'stock_minimo');
        }

        return $consulta;
    }

    private function tintas(): Builder
    {
        $consulta = app(TintasTable::class)->query(['filtroEstado' => $this->filtros['estado'] ?? '', 'filtroColor' => $this->filtros['color'] ?? '']);
        if (isset($this->filtros['marca'])) {
            $consulta->where('marca_id', $this->filtros['marca']);
        }
        if (isset($this->filtros['referencia'])) {
            $consulta->where('nombre', $this->filtros['referencia']);
        }

        return $consulta;
    }

    /** @return array<string, string|int|float|null> */
    private function fila(string $tipo, Model $item): array
    {
        if ($item instanceof PrestamoDetalle) {
            $prestamo = $item->prestamo;

            return [
                'prestamo' => (string) $prestamo->id, 'fecha' => $prestamo->fecha_prestamo->format('d/m/Y H:i'),
                ...PrestamosTable::asset($item), 'departamento' => $prestamo->departamentoDestino?->nombre,
                'responsable' => $prestamo->persona_recibe, 'pendiente' => $item->cantidad_pendiente,
                'unidad' => $item->equipo_id ? 'Unidad' : $item->herramienta?->unidadMedida?->nombre_singular,
            ];
        }

        $estado = $item->activo ? 'Activo' : 'Inactivo';
        $nombre = match ($tipo) {
            'equipos' => trim(implode(' ', [$item->tipoEquipo?->nombre, $item->marca?->nombre, $item->modelo])),
            'tintas' => $item->nombre.' · '.$item->color,
            default => $item->nombre,
        };
        if ($this->reporte->clave === 'inventario.inactivos') {
            return [
                'tipo' => $this->reporte->articulos()[$tipo], 'id' => $item->id,
                'codigo' => match ($tipo) {
                    'equipos' => $item->numero_inventario,
                    'herramientas' => $item->codigo_interno,
                    'tintas' => $item->nombre,
                    default => null,
                },
                'nombre' => $nombre, 'estado' => $estado,
            ];
        }

        if ($item instanceof Equipo) {
            return [
                'codigo' => $item->numero_inventario, 'categoria' => $item->categoria?->nombre, 'tipo' => $item->tipoEquipo?->nombre,
                'marca' => $item->marca?->nombre, 'modelo' => $item->modelo, 'serie' => $item->numero_serie,
                'departamento' => $item->departamento?->nombre, 'disponibilidad' => $item->activo && $item->reservado ? 'Reservado' : EquiposTable::status($item),
                'estado' => $estado,
            ];
        }

        $unidad = $item instanceof Tinta ? 'Botella' : $item->unidadMedida?->nombre_singular;
        $actual = $item instanceof Tinta ? round($item->existencia_equivalente, 4) : (float) $item->cantidad_actual;
        $minimo = (float) ($item instanceof Tinta ? $item->stock_minimo_botellas : $item->stock_minimo);
        if ($this->reporte->clave === 'inventario.existencias-bajas') {
            return [
                'tipo' => $this->reporte->articulos()[$tipo], 'nombre' => $nombre, 'actual' => $actual, 'minimo' => $minimo,
                'unidad' => $unidad, 'faltante' => round($minimo - $actual, 4),
            ];
        }

        return match ($tipo) {
            'herramientas' => [
                'codigo' => $item->codigo_interno, 'nombre' => $nombre, 'categoria' => $item->categoria?->nombre,
                'control' => $item->tipo_control === 'individual' ? 'Individual' : 'Por cantidad', 'unidad' => $unidad,
                'actual' => $actual, 'disponible' => $item->activo ? HerramientasTable::available($item) : 0,
                'prestada' => round((float) $item->cantidad_prestada_pendiente - (float) $item->reservada, 2),
                'reservada' => (float) $item->reservada, 'estado' => $estado,
            ],
            'insumos' => [
                'nombre' => $nombre, 'categoria' => $item->categoria?->nombre, 'unidad' => $unidad,
                'actual' => $actual, 'minimo' => $minimo, 'estado' => $estado,
            ],
            'tintas' => [
                'nombre' => $item->nombre, 'marca' => $item->marca?->nombre, 'color' => $item->color, 'completas' => $item->botellas_completas,
                'abierta' => (float) $item->porcentaje_botella_abierta, 'actual' => $actual, 'estado' => $estado,
            ],
        };
    }
}
