<?php

namespace App\Services\Administracion\Auditorias;

use App\Models\Auditoria;
use App\Models\User;
use App\Services\Administracion\Permisos\CatalogoPermisos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class RegistrarAuditoria
{
    /* Registrar creación */

    /** @param list<string> $campos */
    public static function creacion(
        Model $modelo,
        array $campos,
        ?int $usuarioId = null,
    ): void {
        if (! $modelo->exists) {
            throw new \LogicException(
                'No se puede auditar un registro que no ha sido guardado.'
            );
        }

        self::registrar(
            $modelo,
            'creacion',
            null,
            $modelo->only($campos),
            $usuarioId,
        );
    }

    /* Guardar actualización y registrar cambios */

    /** @param list<string>|null $campos */
    public static function guardarActualizacion(
        Model $modelo,
        ?array $campos = null,
        ?int $usuarioId = null,
    ): bool {
        if (! $modelo->exists) {
            throw new \LogicException(
                'No se puede actualizar un registro inexistente.'
            );
        }

        $valoresNuevos = $modelo->getDirty();

        if (empty($valoresNuevos)) {
            return false;
        }

        if ($campos !== null) {
            $valoresNuevos = $modelo->only(array_values(array_intersect($campos, array_keys($valoresNuevos))));
        }

        $valoresAnteriores = [];

        foreach ($valoresNuevos as $campo => $valor) {
            $valoresAnteriores[$campo] =
                $modelo->getOriginal($campo);
        }

        $modelo->save();

        if ($valoresNuevos !== []) {
            self::registrar($modelo, 'actualizacion', $valoresAnteriores, $valoresNuevos, $usuarioId);
        }

        return true;
    }

    /* Registrar activación o desactivación */

    public static function cambioEstado(
        Model $modelo,
        bool $estadoAnterior,
        bool $estadoNuevo
    ): void {
        if ($estadoAnterior === $estadoNuevo) {
            return;
        }

        self::registrar(
            $modelo,
            $estadoNuevo ? 'activacion' : 'desactivacion',
            ['activo' => $estadoAnterior],
            ['activo' => $estadoNuevo]
        );
    }

    /* Registrar cambio de rol */

    public static function cambioRol(
        User $modelo,
        string $rolAnterior,
        string $rolNuevo
    ): void {
        if ($rolAnterior === $rolNuevo) {
            return;
        }

        $anteriores = explode(', ', $rolAnterior);
        $roles = Role::query()->where('guard_name', 'web')
            ->whereIn('name', [...$anteriores, $rolNuevo])->with('permissions')->get()->keyBy('name');
        $permisos = static function (string $nombre) use ($roles): array {
            if ($nombre === User::ROL_SUPERADMINISTRADOR) {
                return array_keys(CatalogoPermisos::todos());
            }

            return $roles->get($nombre)?->permissions->pluck('name')->all() ?? [];
        };

        self::registrarAcceso($modelo, 'cambio_rol',
            array_unique(array_merge(...array_map($permisos, $anteriores))),
            $permisos($rolNuevo), $rolAnterior, $rolNuevo);
    }

    /**
     * @param  list<string>  $antes
     * @param  list<string>  $despues
     */
    public static function permisos(Role|User $destino, array $antes, array $despues, bool $restablecer = false): void
    {
        $accion = match (true) {
            $destino instanceof Role => 'permisos_rol',
            $restablecer => 'restablecimiento_individual',
            array_diff($antes, $despues) === [] => 'asignacion_individual',
            array_diff($despues, $antes) === [] => 'retiro_individual',
            default => 'cambio_permisos_individuales',
        };
        $rol = $destino instanceof Role ? $destino->name : $destino->rolPrincipal();
        self::registrarAcceso($destino, $accion, $antes, $despues, $rol, $rol);
    }

    /**
     * @param  array<int, string>  $antes
     * @param  array<int, string>  $despues
     */
    private static function registrarAcceso(
        Role|User $destino, string $accion, array $antes, array $despues, ?string $rolAnterior, ?string $rolNuevo
    ): void {
        sort($antes, SORT_STRING);
        sort($despues, SORT_STRING);
        if ($antes === $despues && $rolAnterior === $rolNuevo) {
            return;
        }

        self::registrar($destino, $accion, [
            'rol' => $rolAnterior,
            'permisos' => $antes,
        ], [
            'rol' => $rolNuevo,
            'destino' => $destino->name,
            'responsable' => Auth::user()?->name ?? 'Sistema',
            'permisos' => $despues,
            'agregados' => array_values(array_diff($despues, $antes)),
            'retirados' => array_values(array_diff($antes, $despues)),
            'resultado' => 'exitoso',
        ]);
    }

    /* Registrar cambio de contraseña sin exponer datos sensibles */

    public static function cambioContrasena(
        Model $modelo
    ): void {
        self::registrar(
            $modelo,
            'cambio_contrasena',
            null,
            ['contrasena_modificada' => true]
        );
    }

    /**
     * Registra un evento de autenticación sin almacenar credenciales, códigos o tokens.
     *
     * @param  array<string, bool|string>  $detalles
     */
    public static function eventoAutenticacion(
        string $accion,
        ?User $usuarioAfectado,
        Request $request,
        array $detalles = [],
        ?int $usuarioResponsableId = null,
    ): void {
        $detalles = array_filter(
            $detalles,
            fn (string $campo): bool => ! Str::contains(
                Str::lower(Str::ascii($campo)),
                ['password', 'contrasena', 'codigo', 'code', 'token', 'cookie', 'session', 'sesion', 'email', 'correo'],
            ),
            ARRAY_FILTER_USE_KEY,
        );

        Auditoria::create([
            'modelo' => 'autenticacion',
            'registro_id' => $usuarioAfectado?->getKey(),
            'accion' => $accion,
            'valores_anteriores' => null,
            'valores_nuevos' => $detalles === [] ? null : $detalles,
            'usuario_id' => $usuarioResponsableId,
            'ip_address' => $request->ip(),
        ]);
    }

    /* Método central de auditoría */

    private static function registrar(
        Model $modelo,
        string $accion,
        ?array $valoresAnteriores,
        ?array $valoresNuevos,
        ?int $usuarioId = null,
    ): void {
        if (! $modelo->exists) {
            throw new \LogicException(
                'El registro debe existir antes de generar su auditoría.'
            );
        }

        Auditoria::create([
            'modelo' => $modelo::class,
            'registro_id' => $modelo->getKey(),
            'accion' => $accion,
            'valores_anteriores' => $valoresAnteriores,
            'valores_nuevos' => $valoresNuevos,
            'usuario_id' => $usuarioId ?? Auth::id(),
            'ip_address' => request()->ip(),
        ]);
    }
}
