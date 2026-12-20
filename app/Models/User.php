<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\Administracion\Permisos\CatalogoPermisos;
use App\Services\Administracion\Usuarios\ProtegerSuperadministrador;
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
#[Hidden(['password', 'remember_token', 'report_preferences', 'notification_preferences'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable {
        HasRoles::hasPermissionTo as private tienePermisoSpatie;
    }

    public const ROL_SUPERADMINISTRADOR = 'super_admin';

    public const ROL_ADMINISTRADOR = 'Administrador';

    public const ROL_TECNICO = 'Técnico';

    public const ROLES_VISIBLES = [
        self::ROL_SUPERADMINISTRADOR => 'Superadministrador',
        self::ROL_ADMINISTRADOR => 'Administrador',
        self::ROL_TECNICO => 'Técnico',
    ];

    public function recibeNotificacion(string $categoria): bool
    {
        return $this->notification_preferences[$categoria] ?? true;
    }

    public function esSuperadministradorActivo(): bool
    {
        return $this->activo && $this->hasRole(self::ROL_SUPERADMINISTRADOR, 'web');
    }

    /** Apply the same restrictions to Spatie checks by name, ID or model. */
    public function hasPermissionTo(mixed $permission, ?string $guardName = null): bool
    {
        if (! $this->activo) {
            return false;
        }

        $permiso = $this->filterPermission($permission, $guardName);
        $definicion = CatalogoPermisos::todos()[$permiso->name] ?? null;
        if ($definicion === null || $this->esSuperadministradorActivo()) {
            return $this->tienePermisoSpatie($permiso, $guardName);
        }

        if ($permiso->guard_name !== 'web' || $definicion['alcance'] === 'exclusivo') {
            return false;
        }

        if ($definicion['alcance'] !== 'operativo' && ! $this->hasRole(self::ROL_ADMINISTRADOR, 'web')) {
            return false;
        }

        if ($permiso->name === CatalogoPermisos::DELEGACION) {
            return $this->hasDirectPermission($permiso);
        }

        if (! $this->tienePermisoSpatie($permiso, $guardName)) {
            return false;
        }

        foreach ($definicion['requiere'] as $requisito) {
            if (! $this->checkPermissionTo($requisito, 'web')) {
                return false;
            }
        }

        return true;
    }

    public function rutaInicio(): string
    {
        return $this->can('dashboard.ver') ? 'dashboard' : 'perfil.show';
    }

    public function puedeAdministrarSistema(): bool
    {
        return $this->activo && $this->hasRole([self::ROL_SUPERADMINISTRADOR, self::ROL_ADMINISTRADOR], 'web');
    }

    public function puedeGestionarPermisosIndividuales(): bool
    {
        return $this->esSuperadministradorActivo()
            || ($this->activo && $this->hasRole(self::ROL_ADMINISTRADOR, 'web') && $this->can(CatalogoPermisos::DELEGACION));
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
            'report_preferences' => 'array',
            'notification_preferences' => 'array',
            'password' => 'hashed',
            'activo' => 'boolean',
        ];
    }
}
