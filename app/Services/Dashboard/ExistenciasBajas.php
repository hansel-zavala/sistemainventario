<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Services\Reportes\ConsultaInventario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

final class ExistenciasBajas
{
    /**
     * @param  array<string, array{fuentes: list<string>}>  $widgets
     * @return array<string, array{resumen: array{total_bajas: int, agotadas: int}, articulos: list<Model>}|null>
     */
    public function consultar(array $widgets): array
    {
        $alertas = $widgets['alertas']['fuentes'] ?? [];
        $fuentes = [...$alertas, ...($widgets['seguimiento']['fuentes'] ?? []),
            ...array_intersect($widgets['inventario']['fuentes'] ?? [], ['insumos', 'tintas'])];
        $resultados = [];
        foreach (array_intersect(['herramientas', 'insumos', 'tintas'], $fuentes) as $tipo) {
            $saldo = $tipo === 'tintas' ? 'botellas_completas * 100 + porcentaje_botella_abierta' : 'cantidad_actual';
            $consulta = ConsultaInventario::existenciasBajas($tipo)->reorder();
            try {
                $articulos = [];
                $agotadas = "COUNT(CASE WHEN $saldo = 0 THEN 1 END)";
                if (in_array($tipo, $alertas, true)) {
                    // Window counts cover all matches before limiting the alert preview.
                    $campos = $tipo === 'tintas'
                        ? ['color', 'botellas_completas', 'porcentaje_botella_abierta', 'stock_minimo_botellas']
                        : ['unidad_medida_id', 'cantidad_actual', 'stock_minimo'];
                    $articulos = $consulta->select(['id', 'nombre', ...$campos])
                        ->selectRaw("COUNT(*) OVER () as total_bajas, $agotadas OVER () as agotadas")
                        ->orderByRaw($saldo)->orderBy('id')->limit(6)->get()->all();
                    $fila = $articulos[0] ?? null;
                } else {
                    $fila = $consulta->toBase()->selectRaw("COUNT(*) as total_bajas, $agotadas as agotadas")->first();
                }
                $resumen = ['total_bajas' => (int) ($fila->total_bajas ?? 0), 'agotadas' => (int) ($fila->agotadas ?? 0)];
                $resultados[$tipo] = compact('resumen', 'articulos');
            } catch (QueryException $error) {
                report($error);
                $resultados[$tipo] = null;
            }
        }

        return $resultados;
    }
}
