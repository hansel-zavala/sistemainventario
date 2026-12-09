<?php

namespace Database\Factories;

use App\Models\DiagnosticoTaller;
use App\Models\ServicioTaller;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiagnosticoTaller>
 */
class DiagnosticoTallerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'servicio_id' => ServicioTaller::factory(),
            'fecha' => today()->toDateString(),
            'departamento' => 'Informática',
            'tipo_aparato' => 'Impresora',
            'descripcion_fallo' => 'Los rodillos de alimentación presentan desgaste y deben reemplazarse.',
            'tecnico_asignado' => fake()->name(),
        ];
    }
}
