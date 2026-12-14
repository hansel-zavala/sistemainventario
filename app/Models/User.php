<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\ProtegerSuperadministrador;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'activo'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    public const ROL_SUPERADMINISTRADOR = 'super_admin';

    public const ROL_ADMINISTRADOR = 'Administrador';

    public const ROL_TECNICO = 'Técnico';

    public const ROLES_VISIBLES = [
        self::ROL_SUPERADMINISTRADOR => 'Superadministrador',
        self::ROL_ADMINISTRADOR => 'Administrador',
        self::ROL_TECNICO => 'Técnico',
    ];

    public function esSuperadministradorActivo(): bool
    {
        return $this->activo && $this->hasRole(self::ROL_SUPERADMINISTRADOR, 'web');
    }

    public function puedeAdministrarSistema(): bool
    {
        return $this->activo && $this->hasRole([self::ROL_SUPERADMINISTRADOR, self::ROL_ADMINISTRADOR], 'web');
    }

    public function puedeEditarUsuario(User $usuario): bool
    {
        return $this->esSuperadministradorActivo()
            || ($this->puedeAdministrarSistema() && $usuario->hasExactRoles([self::ROL_TECNICO], 'web'));
    }

    public function rolPrincipal(): ?string
    {
        return $this->hasRole(self::ROL_SUPERADMINISTRADOR, 'web')
            ? self::ROL_SUPERADMINISTRADOR
            : $this->getRoleNames()->first();
    }

    public function rolesVisibles(): string
    {
        return $this->getRoleNames()->map(fn (string $rol): string => self::ROLES_VISIBLES[$rol] ?? $rol)->implode(', ');
    }

    public function delete(): ?bool
    {
        if (! $this->exists) {
            return parent::delete();
        }

        return $this->getConnection()->transaction(function (): ?bool {
            ProtegerSuperadministrador::bloquearRol();
            $usuario = self::query()->lockForUpdate()->find($this->getKey());
            if ($usuario !== null) {
                ProtegerSuperadministrador::comprobarBaja($usuario, 'usuario');
            }

            return parent::delete();
        }, 3);
    }

    /** @param Builder<User> $query */
    #[Scope]
    protected function disponiblesParaTaller(Builder $query): void
    {
        $query->where('activo', true)
            ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', array_keys(self::ROLES_VISIBLES))->where('guard_name', 'web'));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'activo' => 'boolean',
        ];
    }
}
