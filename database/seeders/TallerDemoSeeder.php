<?php

namespace Database\Seeders;

use App\Models\IngresoTaller;
use App\Models\ServicioTaller;
use Illuminate\Database\Seeder;

class TallerDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('local', 'testing')) {
            $ingreso = IngresoTaller::factory()->emitido()->create();
            ServicioTaller::factory()->create([
                'ingreso_id' => $ingreso->id,
                'registrado_por' => $ingreso->tecnico_id,
                'departamento' => $ingreso->departamento_nombre,
                'usuario' => $ingreso->entregado_por,
                'tipo_aparato' => $ingreso->tipo_equipo,
                'falla_reportada' => $ingreso->motivo,
                'tecnico_asignado' => $ingreso->tecnico_nombre,
            ]);
        }
    }
}
