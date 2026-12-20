<?php

declare(strict_types=1);

namespace App\Services\Administracion\Permisos;

use App\Models\User;
use App\Services\Administracion\Auditorias\RegistrarAuditoria;
use App\Services\Administracion\Usuarios\ProtegerSuperadministrador;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class AdministrarPermisos
{
    public function __construct(private readonly PermissionRegistrar $registrar) {}

    /** @return array{habilitados: list<string>, editables: list<string>, usuarios: int} */
    public function consultarRol(string $nombre): array
    {
        $this->autorizarRoles();
        $rol = $this->rol($nombre);

        return [
            'habilitados' => $nombre === User::ROL_SUPERADMINISTRADOR
                ? array_keys(CatalogoPermisos::todos())
                : $rol->getPermissionNames()->all(),
            'editables' => CatalogoPermisos::asignables($nombre),
            'usuarios' => $rol->users()->count(),
        ];
    }

    /**
     * @param  list<string>  $agregar
     * @param  list<string>  $retirar
     */
    public function actualizarRol(string $nombre, array $agregar, array $retirar): void
    {
        DB::transaction(function () use ($nombre, $agregar, $retirar): void {
            ProtegerSuperadministrador::bloquearRol();
            $this->autorizarRoles();
            if ($nombre === User::ROL_SUPERADMINISTRADOR) {
                throw new AuthorizationException;
            }

            $rol = $this->rol($nombre);
            $this->aplicar($rol, $agregar, $retirar, CatalogoPermisos::asignables($nombre), []);
        }, 3);
    }

    /** @return array{heredados: list<string>, directos: list<string>, efectivos: list<string>, editables: list<string>, puedeRestablecer: bool} */
    public function consultarUsuario(int $usuarioId): array
    {
        [$responsable, $usuario] = $this->autorizarUsuario($usuarioId);
        $heredados = $usuario->getPermissionsViaRoles()->pluck('name')->unique()->values()->all();
        $directos = $usuario->getDirectPermissions()->pluck('name')->all();
        $alcance = $this->alcance($responsable, $usuario);

        return [
            'heredados' => $heredados,
            'directos' => $directos,
            'efectivos' => $this->efectivos($usuario),
            'editables' => array_values(array_diff($alcance, $heredados)),
            'puedeRestablecer' => $directos !== [] && ($responsable->esSuperadministradorActivo() || array_diff($directos, $alcance) === []),
        ];
    }

    /**
     * @param  list<string>  $agregar
     * @param  list<string>  $retirar
     */
    public function actualizarUsuario(int $usuarioId, array $agregar, array $retirar): void
    {
        DB::transaction(function () use ($usuarioId, $agregar, $retirar): void {
            ProtegerSuperadministrador::bloquearRol();
            [$responsable, $usuario] = $this->autorizarUsuario($usuarioId, true);
            $heredados = $usuario->getPermissionsViaRoles()->pluck('name')->all();
            $editables = array_diff($this->alcance($responsable, $usuario), $heredados);

            $this->aplicar($usuario, $agregar, $retirar, $editables, $heredados);
        }, 3);
    }

    public function restablecerUsuario(int $usuarioId): void
    {
        DB::transaction(function () use ($usuarioId): void {
            ProtegerSuperadministrador::bloquearRol();
            [$responsable, $usuario] = $this->autorizarUsuario($usuarioId, true);
            $directos = $usuario->getDirectPermissions()->pluck('name')->all();
            if (! $responsable->esSuperadministradorActivo() && array_diff($directos, $this->alcance($responsable, $usuario)) !== []) {
                throw new AuthorizationException;
            }

            if ($directos !== []) {
                $usuario->syncPermissions([]);
                RegistrarAuditoria::permisos($usuario, $directos, [], restablecer: true);
            }
        }, 3);
    }

    private function responsable(): User
    {
        $responsable = User::query()->find(Auth::id());
        if (! $responsable?->activo) {
            throw new AuthorizationException;
        }

        return $responsable;
    }

    private function autorizarRoles(): void
    {
        if (! $this->responsable()->esSuperadministradorActivo()) {
            throw new AuthorizationException;
        }
    }

    private function rol(string $nombre): Role
    {
        if (! isset(User::ROLES_VISIBLES[$nombre])) {
            throw new AuthorizationException;
        }

        return Role::query()->where('name', $nombre)->where('guard_name', 'web')->firstOrFail();
    }

    /** @return array{User, User} */
    private function autorizarUsuario(int $usuarioId, bool $bloquear = false): array
    {
        $responsable = $this->responsable();
        if ($responsable->id === $usuarioId || ! $responsable->puedeGestionarPermisosIndividuales()) {
            throw new AuthorizationException;
        }

        $consulta = User::query()->with(['roles.permissions', 'permissions']);
        if ($bloquear) {
            $consulta->lockForUpdate();
        }
        $usuario = $consulta->findOrFail($usuarioId);
        if ($usuario->hasRole(User::ROL_SUPERADMINISTRADOR, 'web') || ! $responsable->puedeEditarUsuario($usuario)
            || ! $usuario->hasRole([User::ROL_ADMINISTRADOR, User::ROL_TECNICO], 'web')) {
            throw new AuthorizationException;
        }

        return [$responsable, $usuario];
    }

    /** @return list<string> */
    private function alcance(User $responsable, User $usuario): array
    {
        if ($responsable->esSuperadministradorActivo()) {
            $rol = $usuario->hasRole(User::ROL_ADMINISTRADOR, 'web') ? User::ROL_ADMINISTRADOR : User::ROL_TECNICO;

            return CatalogoPermisos::asignables($rol, true);
        }

        return array_values(array_intersect(CatalogoPermisos::asignables(User::ROL_TECNICO), $this->efectivos($responsable)));
    }

    /** @return list<string> */
    private function efectivos(User $usuario): array
    {
        $asignados = $usuario->getAllPermissions()->pluck('name')->unique();

        return $asignados->filter(fn (string $nombre): bool => $usuario->can($nombre))->values()->all();
    }

    /**
     * @param  list<string>  $agregar
     * @param  list<string>  $retirar
     * @param  array<int, string>  $editables
     * @param  list<string>  $heredados
     */
    private function aplicar(Role|User $destino, array $agregar, array $retirar, array $editables, array $heredados): void
    {
        foreach ([$agregar, $retirar] as $lista) {
            if (! array_is_list($lista) || array_filter($lista, 'is_string') !== $lista || count(array_unique($lista)) !== count($lista)) {
                throw ValidationException::withMessages(['permisos' => 'La lista de permisos no es válida.']);
            }
        }

        if (array_intersect($agregar, $retirar) !== []) {
            throw ValidationException::withMessages(['permisos' => 'Un permiso no puede agregarse y retirarse a la vez.']);
        }

        if (array_diff([...$agregar, ...$retirar], $editables) !== []) {
            throw new AuthorizationException;
        }

        $actuales = $destino->getPermissionNames()->all();
        $finales = array_unique([...array_diff($actuales, $retirar), ...$agregar]);
        $efectivos = array_unique([...$finales, ...$heredados]);
        $catalogo = CatalogoPermisos::todos();
        foreach ($efectivos as $nombre) {
            $faltantes = array_diff($catalogo[$nombre]['requiere'] ?? [], $efectivos);
            if ($faltantes !== []) {
                throw ValidationException::withMessages(['permisos' => $nombre.' requiere '.implode(', ', $faltantes).'.']);
            }
        }

        if (array_diff($actuales, $finales) === [] && array_diff($finales, $actuales) === []) {
            return;
        }

        $permisos = Permission::query()->where('guard_name', 'web')->whereIn('name', $finales)->get();
        if (array_diff($finales, $permisos->pluck('name')->all()) !== []) {
            throw ValidationException::withMessages(['permisos' => 'Algunos permisos ya no están disponibles. Actualiza la página y revisa la selección.']);
        }

        $destino->syncPermissions($permisos);
        RegistrarAuditoria::permisos($destino, $actuales, $permisos->pluck('name')->all());
        if ($destino instanceof Role) {
            DB::afterCommit(fn () => $this->registrar->forgetCachedPermissions());
        }
    }
}
