<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use App\Models\User;
use App\Services\EntradasTable;
use App\Services\HistorialMovimientosTable;
use App\Services\MovimientosTable;
use App\Services\PrestamosTable;
use App\Services\SalidasTable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

final readonly class ReporteMovimiento extends Reporte implements ReporteExportable
{
    /** @return list<self> */
    public static function catalogo(User $usuario): array
    {
        $definiciones = [
            'entradas' => ['Entradas de inventario', 'Consulta los artículos ingresados y sus saldos antes y después de la entrada.', 'entry', 'movimientos.entradas', [
                ...EntradasTable::COLUMNS, 'unidad' => 'Unidad actual',
            ]],
            'salidas' => ['Salidas de inventario', 'Revisa cantidades entregadas, destinos, personas receptoras y motivos.', 'exit', 'movimientos.salidas', [
                ...SalidasTable::COLUMNS, 'unidad' => 'Unidad actual',
            ]],
            'prestamos' => ['Préstamos', 'Consulta cada artículo del préstamo y sus cantidades devueltas y pendientes a la fecha.', 'loan', 'movimientos.prestamos', [
                'prestamo' => 'N.º de préstamo', 'fecha' => 'Fecha del préstamo', 'destino' => 'Departamento', 'receptor' => 'Responsable',
                'tipo' => 'Tipo', 'codigo' => 'Código', 'articulo' => 'Artículo', 'unidad' => 'Unidad actual', 'prestado' => 'Prestado',
                'devuelto' => 'Devuelto', 'pendiente' => 'Pendiente', 'estado' => 'Estado del préstamo', 'estado_detalle' => 'Estado del artículo', 'usuario' => 'Registrado por',
            ]],
            'devoluciones' => ['Devoluciones', 'Revisa las entregas parciales y completas por fecha de devolución y el saldo pendiente actual.', 'return', 'movimientos.devoluciones', [
                'fecha' => 'Fecha de devolución', 'prestamo' => 'N.º de préstamo', 'tipo' => 'Tipo', 'articulo' => 'Artículo',
                'devuelto' => 'Devuelto en esta entrega', 'pendiente' => 'Pendiente actual', 'unidad' => 'Unidad actual',
                'destino' => 'Departamento', 'usuario' => 'Recibido por', 'observaciones' => 'Observaciones',
            ]],
            'recargas' => ['Recargas de tinta', 'Compara el consumo de cada botella con los niveles de la impresora antes y después de la recarga.', 'refill', 'inventario.recargas', [
                'recarga' => 'N.º de recarga', 'fecha' => 'Fecha', 'impresora' => 'Impresora', 'inventario' => 'N.º de inventario',
                'departamento' => 'Procedencia actual', 'tinta' => 'Referencia de tinta', 'color' => 'Color', 'consumo' => 'Botella consumida (%)',
                'nivel_anterior' => 'Nivel anterior (%)', 'nivel_posterior' => 'Nivel posterior (%)', 'usuario' => 'Técnico',
            ]],
            'historial' => ['Historial de movimientos', 'Consolida aperturas, entradas, salidas, préstamos, devoluciones, recargas y actividad autorizada de Taller.', 'history', 'historial.movimientos', [
                'referencia' => 'Referencia', ...HistorialMovimientosTable::EXPORT_COLUMNS, 'unidad' => 'Unidad actual',
            ]],
        ];

        $reportes = [];
        foreach ($definiciones as $clave => [$nombre, $descripcion, $icono, $origen, $columnas]) {
            $formatos = $usuario->can($origen.'.exportar')
                ? array_values(array_filter(['pdf', 'excel'], static fn (string $formato): bool => $usuario->can('reportes.'.$formato)))
                : [];
            $reportes[] = new self('movimientos.'.$clave, $nombre, $descripcion, 'movimientos', $icono, [$origen.'.ver'], $columnas,
                palabrasClave: array_values($columnas), formatos: $formatos, historico: true,
                dependencias: ['tipoArticulo' => ['articulo'], 'impresora' => ['tinta', 'color'], 'tinta' => ['color']]);
        }

        return $reportes;
    }

    public function filtros(array $seleccion): array
    {
        $consulta = new OpcionesMovimiento($this->clave);
        $campo = static fn (string $etiqueta, array $opciones): array => compact('etiqueta', 'opciones');
        $campos = match ($this->clave) {
            'movimientos.entradas', 'movimientos.salidas' => [
                'tipoArticulo' => $campo('Tipo de artículo', MovimientosTable::TYPES),
                'articulo' => $campo('Artículo', $consulta->articulos($seleccion['tipoArticulo'] ?? '')),
            ],
            'movimientos.prestamos' => [
                'estado' => $campo('Estado del préstamo', PrestamosTable::STATES),
                'tipoArticulo' => $campo('Tipo de artículo', PrestamosTable::TYPES),
                'articulo' => $campo('Artículo', $consulta->articulos($seleccion['tipoArticulo'] ?? '')),
            ],
            'movimientos.devoluciones' => [
                'prestamo' => $campo('Préstamo', $consulta->prestamosDevueltos()),
                'tipoArticulo' => $campo('Tipo de artículo', ['equipo' => 'Equipo', 'herramienta' => 'Herramienta']),
            ],
            'movimientos.recargas' => [
                'impresora' => $campo('Impresora', $consulta->impresoras()),
                'tinta' => $campo('Referencia de tinta', $consulta->tintas($seleccion['impresora'] ?? '')),
                'color' => $campo('Color', $consulta->colores($seleccion['impresora'] ?? '', $seleccion['tinta'] ?? '')),
            ],
            'movimientos.historial' => [
                'movimiento' => $campo('Movimiento', OpcionesMovimiento::tiposHistorial()),
                'tipoArticulo' => $campo('Tipo de artículo', $consulta->articulosHistorial()),
            ],
        };

        if (! in_array($this->clave, ['movimientos.entradas', 'movimientos.historial'], true)) {
            $campos['departamento'] = $campo($this->clave === 'movimientos.recargas' ? 'Procedencia actual de la impresora' : 'Departamento de destino', $consulta->departamentos());
        }
        $campos['usuario'] = $campo('Usuario responsable', $consulta->usuarios());

        return $campos;
    }

    public function vistaPrevia(array $filtros): LengthAwarePaginator
    {
        $consulta = new ConsultaMovimiento($this->clave, $filtros);

        return $consulta->query()->paginate(15)->through($consulta->fila(...));
    }

    public function filas(array $filtros): iterable
    {
        $consulta = new ConsultaMovimiento($this->clave, $filtros);

        return $consulta->query()->lazy(500)->map($consulta->fila(...));
    }

    public function totales(array $filtros): array
    {
        return (new ConsultaMovimiento($this->clave, $filtros))->totales();
    }

    public function formatosPara(array $filtros): array
    {
        if ($this->clave !== 'movimientos.historial') {
            return $this->formatos;
        }

        $usuario = auth()->user();
        $origenes = OpcionesMovimiento::origenesHistorial($usuario);
        if (isset($filtros['movimiento'])) {
            $origenes = array_intersect_key($origenes, [$filtros['movimiento'] => true]);
        }
        foreach (array_unique($origenes) as $origen) {
            if (! $usuario->can($origen.'.exportar')) {
                return [];
            }
        }

        return $origenes === [] ? [] : $this->formatos;
    }

    public function periodo(array $filtros): string
    {
        if (! isset($filtros['desde']) && ! isset($filtros['hasta'])) {
            return 'Todo el historial';
        }

        $fecha = static fn (string $valor): string => Carbon::parse($valor)->format('d/m/Y');

        return (isset($filtros['desde']) ? $fecha($filtros['desde']) : 'Sin inicio').' — '.(isset($filtros['hasta']) ? $fecha($filtros['hasta']) : 'Sin límite');
    }
}
