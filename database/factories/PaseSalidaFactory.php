<?php

namespace Database\Factories;

use App\Models\PaseSalida;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PaseSalida>
 */
class PaseSalidaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'token' => (string) Str::uuid(),
            'registrado_por' => User::factory(),
            'fecha_salida' => today()->toDateString(),
            'destino' => 'Almacén de demostración',
            'responsable' => fake()->name(),
            'tecnico_asignado' => fake()->name(),
            'justificacion' => 'Traslado de equipo para mantenimiento.',
            'tipo_equipo' => 'Computadora portátil',
            'marca' => 'Marca de demostración',
            'modelo' => 'Modelo de demostración',
            'numero_serie' => 'SER-DEMO',
            'numero_inventario' => 'INV-DEMO',
            'color' => 'Negro',
        ];
    }
}
