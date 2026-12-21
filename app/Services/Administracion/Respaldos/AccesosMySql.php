<?php

namespace App\Services\Administracion\Respaldos;

use App\Services\Administracion\Auditorias\ProteccionAuditorias;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class AccesosMySql
{
    private const CUENTAS = ['app', 'migraciones', 'lectura', 'backup'];

    private const BORRADO = [
        'cache', 'cache_locks', 'sessions', 'password_reset_tokens', 'jobs', 'job_batches',
        'failed_jobs', 'categoria_marca', 'categoria_tipo_equipo', 'model_has_roles',
        'model_has_permissions', 'role_has_permissions', 'notifications',
    ];

    public static function prefijoTemporal(string $base): string
    {
        return 'invrestore'.substr(hash('sha256', $base), 0, 16);
    }

    public function registrarConexiones(): void
    {
        if (config('database.default') !== 'mysql') {
            return;
        }

        foreach (['migraciones', 'lectura', 'backup'] as $perfil) {
            $opciones = config('database.connections.mysql');
            $opciones['url'] = null;
            $opciones['username'] = 'inventario_'.$perfil;
            unset($opciones['password']);
            config(['database.connections.'.$perfil => $opciones]);

            DB::extend($perfil, static function (array $config, string $nombre): Connection {
                $directorio = config('database.inventario_claves');
                if (! $directorio || $config['host'] !== '127.0.0.1' || $config['unix_socket']) {
                    throw new RuntimeException('Se requiere DB_INVENTARIO_CLAVES y MySQL local en 127.0.0.1.');
                }

                $archivo = $directorio.'/'.$config['username'].'.key';
                if (! is_readable($archivo) || ! ($config['password'] = trim(file_get_contents($archivo)))) {
                    throw new RuntimeException('No se encontró la clave de '.$nombre.'.');
                }

                return app('db.factory')->make($config, $nombre);
            });
        }
    }

    /**
     * @param  list<string>  $tablas
     * @return array<string, list<string>>
     */
    public function permisos(string $base, array $tablas): array
    {
        if (! preg_match('/^[A-Za-z0-9_]+$/D', $base)) {
            throw new RuntimeException('Nombre de base de datos no admitido.');
        }

        $esquema = '`'.str_replace('_', '\\_', $base).'`.*';
        $restauracion = '`'.self::prefijoTemporal($base).'%`.*';
        $permisos = [
            'app' => [],
            'migraciones' => ["SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES ON $esquema"],
            'lectura' => ["SELECT ON $esquema"],
            'backup' => [
                "SELECT, SHOW VIEW ON $esquema",
                "SELECT, INSERT, CREATE, DROP, ALTER, INDEX, REFERENCES, LOCK TABLES, CREATE VIEW, SHOW VIEW, TRIGGER, CREATE ROUTINE, ALTER ROUTINE ON $restauracion",
            ],
        ];

        foreach ($tablas as $tabla) {
            if ($tabla === 'migrations') {
                continue;
            }
            $acciones = match ($tabla) {
                'taller_consecutivos' => 'SELECT, UPDATE',
                'auditorias', 'taller_encabezados_emitidos', 'movimiento_inventario_detalles', 'movimientos_inventario', 'prestamo_devoluciones',
                'recargas_tinta', 'recarga_tinta_detalles' => 'SELECT, INSERT',
                'roles', 'permissions' => 'SELECT',
                default => in_array($tabla, self::BORRADO, true) ? 'SELECT, INSERT, UPDATE, DELETE' : 'SELECT, INSERT, UPDATE',
            };

            $permisos['app'][] = $acciones.' ON `'.$base.'`.`'.str_replace('`', '``', $tabla).'`';
        }

        return $permisos;
    }

    public function preparar(string $directorio): void
    {
        $conexion = DB::connection();
        if ($conexion->getDriverName() !== 'mysql' || $conexion->getConfig('host') !== '127.0.0.1' || $conexion->getConfig('unix_socket') || $conexion->getConfig('username') !== 'root') {
            throw new RuntimeException('Ejecute la preparación inicial con el administrador de MySQL local.');
        }

        if (! is_dir($directorio) || ! is_writable($directorio) || str_starts_with(strtolower(realpath($directorio).DIRECTORY_SEPARATOR), strtolower(base_path().DIRECTORY_SEPARATOR))) {
            throw new RuntimeException('Use un directorio privado existente fuera del proyecto.');
        }

        $base = $conexion->getDatabaseName();
        $protegida = DB::table('migrations')->where('migration', ProteccionAuditorias::MIGRACION)->exists();
        if (DB::scalar('SELECT COUNT(*) FROM information_schema.events WHERE event_schema=DATABASE()')
            || DB::scalar('SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema=DATABASE()') !== ($protegida ? 2 : 0)
            || DB::scalar('SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema=DATABASE()') !== ($protegida ? 1 : 0)) {
            throw new RuntimeException('Revise los permisos de respaldo de eventos, triggers y rutinas antes de configurar estas cuentas.');
        }
        if ($protegida) {
            ProteccionAuditorias::verificar();
        }
        $tablas = DB::table('information_schema.tables')->where('table_schema', $base)->where('table_type', 'BASE TABLE')->pluck('TABLE_NAME')->all();
        if (! in_array('auditorias', $tablas, true) || DB::scalar('SELECT @@partial_revokes')
            || DB::table('mysql.user')->whereIn('User', array_map(fn (string $perfil): string => 'inventario_'.$perfil, self::CUENTAS))->exists()
            || DB::table('information_schema.schemata')->where('schema_name', 'like', self::prefijoTemporal($base).'%')->exists()) {
            throw new RuntimeException('Revise el esquema, las cuentas existentes y la configuración de privilegios. No se reemplazaron cuentas.');
        }

        $permisos = $this->permisos($base, $tablas);
        if ($protegida) {
            $permisos['backup'][] = 'EXECUTE ON PROCEDURE '.ProteccionAuditorias::PROCEDIMIENTO;
        }
        $pdo = $conexion->getPdo();
        $creadas = [];
        $archivos = [];
        try {
            foreach (self::CUENTAS as $perfil) {
                $usuario = 'inventario_'.$perfil;
                $cuenta = "'$usuario'@'127.0.0.1'";
                $archivo = $directorio.'/'.$usuario.'.key';
                $clave = bin2hex(random_bytes(32)).'!aA1';
                $salida = fopen($archivo, 'xb');
                if (! $salida) {
                    throw new RuntimeException('No se pudo crear la clave.');
                }
                $archivos[] = $archivo;
                try {
                    if (! chmod($archivo, 0600) || fwrite($salida, $clave) !== strlen($clave)) {
                        throw new RuntimeException('No se pudo guardar la clave.');
                    }
                } finally {
                    fclose($salida);
                }

                $pdo->exec("CREATE USER $cuenta IDENTIFIED BY ".$pdo->quote($clave).' REQUIRE SSL');
                $creadas[] = $cuenta;
                foreach ($permisos[$perfil] as $permiso) {
                    $pdo->exec("GRANT $permiso TO $cuenta");
                }
            }
        } catch (Throwable $error) {
            foreach ($creadas as $cuenta) {
                $pdo->exec("DROP USER $cuenta");
            }
            foreach ($archivos as $archivo) {
                unlink($archivo);
            }
            throw new RuntimeException('No se pudieron preparar las cuentas de MySQL. Código '.$error->getCode());
        }
    }
}
