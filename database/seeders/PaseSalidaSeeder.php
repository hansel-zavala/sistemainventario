<?php

namespace Database\Seeders;

use App\Models\PaseSalida;
use Illuminate\Database\Seeder;

class PaseSalidaSeeder extends Seeder
{
    public function run(): void
    {
        PaseSalida::factory()->create();
    }
}
