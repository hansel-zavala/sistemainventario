<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Models\Insumo;
use App\Models\Tinta;
use App\Services\IngresosTallerTable;
use App\Services\PrestamosTable;
use App\Services\Reportes\ConsultaInventario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class Indicadores
{
    /**
     * @param  array<string, array{fuentes: list<string>}>  $widgets
     * @return array<string, array<string, int>|null>
     */
    public function consultar(array $widgets): array
    {
        $inventario = $widgets['inventario']['fuentes'] ?? [];
        $seguimiento = $widgets['seguimiento']['fuentes'] ?? [];
        $alertas = $widgets['alertas']['fuentes'] ?? [];
        $graficos = [...($widgets['disponibilidad']['fuentes'] ?? []), ...($widgets['taller']['fuentes'] ?? [])];
        $datos = [];
        $bajas = [];
        foreach (array_unique([...$inventario, ...$seguimiento, ...$graficos, ...array_intersect($alertas, ['prestamos', 'taller'])]) as $fuente) {
            try {
                if (in_array($fuente, ['herramientas', 'insumos', 'tintas'], true)
                    && ($fuente !== 'herramientas' || in_array($fuente, $seguimiento, true))) {
                    $bajas[$fuente] = $this->existenciasBajas($fuente);
                }

                if (in_array($fuente, $inventario, true) || $fuente === 'equipos') {
                    $datos[$fuente] = match ($fuente) {
                        'equipos' => $this->equipos(),
                        'herramientas' => $this->herramientas(),
                        'insumos' => ['total' => Insumo::where('activo', true)->count(), ...$bajas[$fuente]],
                        'tintas' => ['total' => Tinta::where('activo', true)->count(), ...$bajas[$fuente]],
                    };
                } elseif ($fuente === 'prestamos') {
                    $datos[$fuente] = $this->prestamos();
                } elseif ($fuente === 'taller') {
                    $datos[$fuente] = $this->taller();
                }
            } catch (QueryException $error) {
                report($error);
                $datos[$fuente] = null;
            }
        }

        $tipos = array_intersect($seguimiento, ['herramientas', 'insumos', 'tintas']);
        if ($tipos !== []) {
            $resumen = array_intersect_key($bajas, array_flip($tipos));
            $datos['bajas'] = count($resumen) === count($tipos) ? [
                'total' => array_sum(array_column($resumen, 'total_bajas')),
                'agotadas' => array_sum(array_column($resumen, 'agotadas')),
            ] : null;
        }

        return $datos;
    }

    /** @return array{total: int, disponibles: int, prestados: int, reservados: int} */
    private function equipos(): array
    {
        $consulta = ConsultaInventario::equipos(['estado' => 'activo'])->reorder();
        $fila = DB::query()->fromSub($consulta, 'equipos_activos')
            ->selectRaw('COUNT(*) as total, COUNT(CASE WHEN NOT esta_prestado THEN 1 END) as disponibles,
                COUNT(CASE WHEN esta_prestado AND NOT reservado THEN 1 END) as prestados,
                COUNT(CASE WHEN reservado THEN 1 END) as reservados')->first();

        return (array) $fila;
    }

    /** @return array{total: int, individuales: int, disponibles: int, prestadas: int} */
    private function herramientas(): array
    {
        $consulta = ConsultaInventario::herramientas(['estado' => 'activo'])->reorder();
        $fila = DB::query()->fromSub($consulta, 'herramientas_activas')
            ->selectRaw("COUNT(*) as total, COUNT(CASE WHEN tipo_control = 'individual' THEN 1 END) as individuales,
                COUNT(CASE WHEN cantidad_actual > cantidad_prestada_pendiente THEN 1 END) as disponibles,
                COUNT(CASE WHEN cantidad_prestada_pendiente > reservada THEN 1 END) as prestadas")->first();

        return (array) $fila;
    }

    /**
     * @param  'herramientas'|'insumos'|'tintas'  $tipo
     * @return array{total_bajas: int, agotadas: int}
     */
    private function existenciasBajas(string $tipo): array
    {
        $agotada = $tipo === 'tintas' ? 'botellas_completas = 0 AND porcentaje_botella_abierta = 0' : 'cantidad_actual = 0';
        $fila = ConsultaInventario::existenciasBajas($tipo)->reorder()->toBase()
            ->selectRaw("COUNT(*) as total_bajas, COUNT(CASE WHEN $agotada THEN 1 END) as agotadas")->first();

        return (array) $fila;
    }

    /** @return array{total: int, parciales: int, vencidos: int} */
    private function prestamos(): array
    {
        $consulta = app(PrestamosTable::class)->query(['filtroEstado' => 'activo'])->reorder()
            ->select('id', 'fecha_prevista_devolucion')
            ->withExists(['detalles as parcial' => static fn (Builder $detalle) => $detalle->where('cantidad_devuelta', '>', 0)]);
        $fila = DB::query()->fromSub($consulta, 'activos')
            ->selectRaw('COUNT(*) as total, COUNT(CASE WHEN parcial THEN 1 END) as parciales,
                COUNT(CASE WHEN fecha_prevista_devolucion < ? THEN 1 END) as vencidos', [now()])->first();

        return (array) $fila;
    }

    /** @return array{total: int, sin_iniciar: int, finalizadas: int} */
    private function taller(): array
    {
        $fila = app(IngresosTallerTable::class)->query([], true)->whereNotNull('ingresos_taller.folio')
            ->reorder()->toBase()->select([])
            ->selectRaw('COUNT(DISTINCT CASE WHEN pase.id IS NULL THEN ingresos_taller.id END) as total,
                COUNT(DISTINCT CASE WHEN pase.id IS NOT NULL THEN ingresos_taller.id END) as finalizadas,
                COUNT(DISTINCT CASE WHEN servicio.id IS NULL THEN ingresos_taller.id END) as sin_iniciar')->first();

        return (array) $fila;
    }
}
