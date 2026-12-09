<?php

namespace Database\Seeders;

use App\Models\DiagnosticoTaller;
use App\Models\ServicioTaller;
use Illuminate\Database\Seeder;

class DiagnosticoTallerSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (app()->environment('local', 'testing')) {
            $servicio = ServicioTaller::factory()->create([
                'departamento' => 'Ingeniería',
                'tipo_aparato' => 'Impresora',
                'marca' => 'Epson',
                'modelo' => 'L3250',
            ]);

            DiagnosticoTaller::factory()->create([
                ...$servicio->only(['departamento', 'tipo_aparato', 'marca', 'modelo', 'tecnico_asignado', 'registrado_por']),
                'servicio_id' => $servicio->id,
                'color' => 'Negro',
            ]);
        }
    }
}
