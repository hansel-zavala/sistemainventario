<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $admin = User::firstOrCreate(
            [
                'email' => 'admin@municipalidad.local',
            ],
            [
                'name' => 'Administrador',
                'password' => Hash::make('Admin12345'),
                'activo' => true,
            ]
        );

        if (! $admin->roles()->exists()) {
            $admin->assignRole(User::ROL_ADMINISTRADOR);
        }
    }
}
