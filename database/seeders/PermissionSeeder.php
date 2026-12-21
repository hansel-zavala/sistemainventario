<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Services\Administracion\Permisos\CatalogoPermisos;
use App\Services\Administracion\Usuarios\ProtegerSuperadministrador;
use App\Services\Compartido\EncabezadoExportacion;
use App\Services\Taller\ConfiguracionTaller;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    public function run(PermissionRegistrar $registrar): void
    {
        $registrar->forgetCachedPermissions();

        DB::transaction(function () use ($registrar): void {
            $this->call(RoleSeeder::class);
            ProtegerSuperadministrador::bloquearRol();

            $claves = array_keys(CatalogoPermisos::todos());
            $existentes = Permission::query()->where('guard_name', 'web')->whereIn('name', $claves)->lockForUpdate()->pluck('name')->all();
            $faltantes = array_diff($claves, $existentes);

            if ($faltantes !== []) {
                $ahora = now();
                Permission::query()->insert(array_map(fn (string $clave): array => [
                    'name' => $clave,
                    'guard_name' => 'web',
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ], array_values($faltantes)));
            }

            // Apply defaults only on the first catalog load, even if a role is later emptied.
            if ($existentes === []) {
                $permisos = Permission::query()->where('guard_name', 'web')->whereIn('name', $claves)->get()->toBase()->keyBy('name');
                foreach ([User::ROL_ADMINISTRADOR, User::ROL_TECNICO] as $nombre) {
                    $rol = Role::findByName($nombre, 'web');
                    $rol->givePermissionTo($permisos->only(CatalogoPermisos::asignables($nombre))
                        ->except([EncabezadoExportacion::PERMISO, ConfiguracionTaller::PERMISO])->values());
                }
            }

            DB::afterCommit(fn () => $registrar->forgetCachedPermissions());
        }, 3);
    }
}
