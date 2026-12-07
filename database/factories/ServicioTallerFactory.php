<?php

namespace Database\Factories;

use App\Models\ServicioTaller;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ServicioTaller>
 */
class ServicioTallerFactory extends Factory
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
            'departamento' => 'Informática',
            'usuario' => fake()->name(),
            'entrega_en' => now()->startOfMinute(),
            'trabajo_realizado' => 'Se verificó el funcionamiento del equipo.',
            'tecnico_asignado' => fake()->name(),
        ];
    }
}
