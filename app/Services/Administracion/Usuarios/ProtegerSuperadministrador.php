<?php

declare(strict_types=1);

namespace App\Services\Administracion\Usuarios;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class ProtegerSuperadministrador
{
    public static function bloquearRol(): ?Role
    {
        // La primera cuenta serializa las operaciones administrativas sin exigir escritura en roles.
        User::query()->orderBy('id')->lockForUpdate()->first(['id']);

        return Role::query()->where('name', User::ROL_SUPERADMINISTRADOR)
            ->where('guard_name', 'web')->first();
    }

    public static function existeActivo(?int $excepto = null): bool
    {
        return User::query()->where('activo', true)
            ->whereHas('roles', fn (Builder $roles) => $roles->where('name', User::ROL_SUPERADMINISTRADOR)->where('guard_name', 'web'))
            ->when($excepto !== null, fn (Builder $usuarios) => $usuarios->whereKeyNot($excepto))
            ->lockForUpdate()->first(['users.id']) !== null;
    }

    public static function comprobarBaja(User $usuario, string $campo): void
    {
        if ($usuario->esSuperadministradorActivo() && ! self::existeActivo($usuario->id)) {
            throw ValidationException::withMessages([
                $campo => 'Debe existir al menos un Superadministrador activo en el sistema.',
            ]);
        }
    }
}
