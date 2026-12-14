<?php

use App\Models\User;
use App\Services\ProtegerSuperadministrador;
use App\Services\RegistrarAuditoria;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('usuarios:inicializar-superadmin {usuario : ID de una cuenta activa existente} {--confirmar : Confirmar la asignación inicial}', function (): int {
    $usuarioId = filter_var($this->argument('usuario'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($usuarioId === false || ! $this->option('confirmar')) {
        $this->error('Indica el ID de una cuenta existente y confirma la asignación con --confirmar.');

        return 1;
    }

    $usuario = User::query()->where('activo', true)->find($usuarioId);
    if ($usuario === null) {
        $this->error('La cuenta debe existir y estar activa.');

        return 1;
    }

    Role::firstOrCreate(['name' => User::ROL_SUPERADMINISTRADOR, 'guard_name' => 'web']);

    return DB::transaction(function () use ($usuarioId): int {
        $rol = ProtegerSuperadministrador::bloquearRol();
        $usuario = User::query()->lockForUpdate()->find($usuarioId);
        if ($rol === null || ! $usuario?->activo) {
            $this->error('La cuenta debe existir y estar activa.');

            return 1;
        }

        if ($usuario->hasExactRoles([User::ROL_SUPERADMINISTRADOR], 'web')) {
            $this->info('La cuenta ya tiene el rol Superadministrador.');

            return 0;
        }

        if (! $usuario->esSuperadministradorActivo() && ProtegerSuperadministrador::existeActivo()) {
            $this->error('Ya existe un Superadministrador activo. Gestiona los cambios posteriores desde Usuarios.');

            return 1;
        }

        $rolAnterior = $usuario->getRoleNames()->implode(', ') ?: 'Sin rol';
        $usuario->syncRoles([$rol]);
        RegistrarAuditoria::cambioRol($usuario, $rolAnterior, User::ROL_SUPERADMINISTRADOR);
        $this->info("Se asignó el rol Superadministrador a la cuenta #{$usuario->id}.");

        return 0;
    }, 3);
})->purpose('Asignar el primer Superadministrador a una cuenta activa existente');
