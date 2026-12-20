<?php

namespace Tests\Feature;

use App\Services\Compartido\RangoFechas;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RangoFechasTest extends TestCase
{
    public function test_filtra_dias_completos_sin_perder_fracciones_ni_incluir_la_medianoche_siguiente(): void
    {
        $filas = DB::query()->selectRaw('1 AS id, NULL AS fecha');
        foreach (['2024-02-28 23:59:59', '2024-02-29 00:00:00', '2024-02-29 23:59:59.999999', '2024-03-01 00:00:00'] as $i => $fecha) {
            $filas->unionAll(DB::query()->selectRaw('? AS id, ? AS fecha', [$i + 2, $fecha]));
        }
        $desde = ['desde' => '2024-02-29'];
        $hasta = ['hasta' => '2024-02-29'];
        foreach ([
            [[], [1, 2, 3, 4, 5]],
            [$desde, [3, 4, 5]],
            [$hasta, [2, 3, 4]],
            [$desde + $hasta, [3, 4]],
            [['hasta' => '2023-02-29'], []],
            [['hasta' => '9999-12-31'], [2, 3, 4, 5]],
        ] as [$filtros, $esperados]) {
            $consulta = DB::query()->fromSub($filas, 'datos')->orderBy('id');
            RangoFechas::aplicar($consulta, 'fecha', $filtros);
            $this->assertEquals($esperados, $consulta->pluck('id')->all());
        }
    }
}
