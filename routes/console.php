<?php

use App\Models\User;
use App\Services\Administracion\Auditorias\ProteccionAuditorias;
use App\Services\Administracion\Auditorias\RegistrarAuditoria;
use App\Services\Administracion\Respaldos\AccesosMySql;
use App\Services\Administracion\Respaldos\CifradoRespaldo;
use App\Services\Administracion\Respaldos\DiagnosticoInventario;
use App\Services\Administracion\Respaldos\GestionRespaldos;
use App\Services\Administracion\Respaldos\MantenimientoInventario;
use App\Services\Administracion\Respaldos\RespaldoInventario;
use App\Services\Administracion\Usuarios\ProtegerSuperadministrador;
use App\Services\Notificaciones\AlertasAutomaticas;
use Illuminate\Foundation\DevCommands;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Spatie\Permission\Models\Role;

app(AccesosMySql::class)->registrarConexiones();

Artisan::command('inventario:permisos-respaldos', function (): int {
    $config = config('database.connections.mysql');
    if (! $this->input->isInteractive() || DB::getDefaultConnection() !== 'mysql' || $config['host'] !== '127.0.0.1'
        || $config['unix_socket'] || $config['url'] || ! preg_match('/^[a-zA-Z0-9_]+$/D', $config['database'])) {
        $this->error('Se requiere una terminal interactiva y MySQL local.');

        return 1;
    }
    $clave = $this->secret('Contraseña de root de MySQL para habilitar las dos tablas de respaldos', false);
    if (! is_string($clave) || $clave === '') {
        return 1;
    }
    try {
        $admin = DB::connectUsing('permisos_respaldos', ['username' => 'root', 'password' => $clave] + $config);
        foreach (['configuracion_respaldos', 'historial_respaldos'] as $tabla) {
            $admin->statement("GRANT SELECT, INSERT, UPDATE ON `{$config['database']}`.`$tabla` TO 'inventario_app'@'127.0.0.1'");
            DB::table($tabla)->count();
        }
        $this->info('Permisos de respaldos verificados.');

        return 0;
    } finally {
        DB::purge('permisos_respaldos');
    }
})->purpose('Autorizar las dos tablas de respaldos para la cuenta de la aplicación');

Artisan::command('inventario:proteger-auditorias', function (): int {
    $config = config('database.connections.mysql');
    if (DB::getDefaultConnection() !== 'mysql' || $config['host'] !== '127.0.0.1' || $config['unix_socket'] || $config['url']) {
        $this->error('La instalación requiere MySQL local en 127.0.0.1.');

        return 1;
    }
    if (! $this->input->isInteractive()) {
        $this->error('Ejecute el comando en una terminal interactiva.');

        return 1;
    }

    $this->info('Base local: '.$config['database'].' (puerto '.$config['port'].')');
    $clave = $this->secret('Contraseña de root de MySQL', false);
    if (! is_string($clave) || $clave === '') {
        $this->error('Se canceló la instalación.');

        return 1;
    }

    $nombre = 'instalacion_auditorias';
    try {
        $conexion = DB::connectUsing($nombre, ['username' => 'root', 'password' => $clave] + $config);
        if (! $conexion->getSchemaBuilder()->hasTable('auditorias') || ! $conexion->getSchemaBuilder()->hasTable('migrations')) {
            $this->error('La base no contiene el esquema de inventario.');

            return 1;
        }
        $resultado = $this->call('migrate', [
            '--database' => $nombre,
            '--path' => ['database/migrations/'.ProteccionAuditorias::MIGRACION.'.php'],
        ]);
        if ($resultado === 0) {
            DB::usingConnection($nombre, ProteccionAuditorias::verificar(...));
            $conexion->statement('GRANT EXECUTE ON PROCEDURE '.ProteccionAuditorias::PROCEDIMIENTO." TO 'inventario_backup'@'127.0.0.1'");
            DB::usingConnection('backup', ProteccionAuditorias::verificar(...));
            $this->info('Auditorías protegidas contra modificaciones y eliminaciones.');
        }

        return $resultado;
    } finally {
        DB::purge($nombre);
    }
})->purpose('Instalar y verificar únicamente los triggers de auditoría con una conexión administrativa temporal');

Artisan::command('inventario:preparar-accesos {directorio}', function (AccesosMySql $accesos): void {
    $accesos->preparar($this->argument('directorio'));
    $this->info('Cuentas locales creadas. Configure DB_USERNAME, DB_PASSWORD, DB_TLS_LOCAL y DB_INVENTARIO_CLAVES.');
})->purpose('Crear las cuatro cuentas locales de MySQL una sola vez sin reemplazar cuentas existentes');

Artisan::command('inventario:diagnosticar', function (DiagnosticoInventario $diagnostico): void {
    $this->info('Diagnóstico guardado en '.$diagnostico->generar());
})->purpose('Revisar el esquema, la integridad y el rendimiento de MySQL');

Artisan::command('inventario:respaldar', function (RespaldoInventario $respaldo): void {
    $this->warn('Se excluyen eventos. Los triggers de auditoría instalados se verifican en origen y se adjuntan al SQL para restauración administrativa.');
    $this->info('Datos y tablas restaurados y verificados en una base temporal. Archivo: '.$respaldo->generar());
})->purpose('Respaldar MySQL y comprobar la restauración en una base temporal');

Artisan::command('alertas:generar', function (AlertasAutomaticas $alertas): void {
    $alertas->generar();
    $this->info('Alertas de inventario, préstamos y taller actualizadas.');
})->purpose('Actualizar las alertas de las cuentas activas');

Artisan::command('inventario:clave-respaldo', function (CifradoRespaldo $cifrado): void {
    $cifrado->inicializar();
    $this->info('Clave creada. Custodie otra copia de inventario_cifrado.key separada de los respaldos.');
})->purpose('Crear una clave de cifrado sin reemplazar claves existentes');

Artisan::command('inventario:mantenimiento {tarea : diario, verificar o crecimiento}
    {--archivo= : Nombre del respaldo cifrado, por defecto el más reciente}
    {--externo : Verificar desde el destino externo}
    {--exportar : Conservar también el SQL recuperado en el directorio privado}', function (MantenimientoInventario $servicio): int {
    $tarea = $this->argument('tarea');
    if (! in_array($tarea, ['diario', 'verificar', 'crecimiento'], true)) {
        $this->error('Tarea de mantenimiento desconocida.');

        return 1;
    }
    try {
        if ($tarea === 'diario') {
            $this->info('Respaldo cifrado verificado: '.$servicio->diario());
            if (! config('database.respaldo_externo')) {
                $this->warn('Solo se guardó la copia local. Configure DB_RESPALDO_EXTERNO.');
            }
        } elseif ($tarea === 'verificar') {
            $this->info('Restauración y consultas verificadas: '.$servicio->verificar($this->option('archivo'), $this->option('exportar'), $this->option('externo')));
        } else {
            $servicio->crecimiento();
            $this->info('Tamaños de tablas registrados.');
        }

        return 0;
    } catch (Throwable $error) {
        $servicio->fallo($tarea, $error);
        $this->error('Falló el mantenimiento. Consulte el registro de la aplicación.');

        return 1;
    }
})->purpose('Respaldar, comprobar una recuperación aislada o registrar el tamaño de las tablas');

Artisan::command('inventario:pendientes', function (GestionRespaldos $gestion, MantenimientoInventario $servicio): int {
    if (! app()->isProduction()) {
        return 0;
    }
    $resultado = Cache::lock(GestionRespaldos::BLOQUEO, 7200)->get(function () use ($gestion, $servicio): int {
        $config = $gestion->preparar();
        $ahora = now();
        $externo = config('database.respaldo_externo');
        $destino = hash('sha256', config('database.connections.mysql.database').'|'.$externo);
        $estado = 0;
        if ($config) {
            $gestion->sincronizar();
            $pendiente = DB::table(GestionRespaldos::HISTORIAL)->where('estado', 'pendiente')->oldest('id')->first();
            if ($pendiente) {
                return $gestion->ejecutar($pendiente->id, $servicio) ? 0 : 1;
            }
        }
        foreach (['diario' => $config->hora ?? '02:05', 'crecimiento' => '03:05', 'verificar' => '04:05'] as $tarea => $hora) {
            if ($config && $tarea === 'diario' && ! $config->automatico) {
                continue;
            }
            $mensual = $tarea === 'verificar';
            $periodo = $ahora->format($mensual ? 'Y-m' : 'Y-m-d');
            $clave = "inventario:mantenimiento:$destino:$tarea";
            if ($ahora->format('H:i') < $hora || ((! $config || $tarea !== 'diario') && Cache::get($clave) === $periodo)) {
                continue;
            }
            $opciones = ['tarea' => $tarea, '--externo' => $mensual && (bool) $externo];
            if ($config && $tarea === 'diario') {
                if (DB::table(GestionRespaldos::HISTORIAL)->where('origen', 'automático')->where('operacion', 'generar')
                    ->where('created_at', '>=', $ahora->copy()->startOfDay())->exists()) {
                    continue;
                }
                $correcto = $gestion->ejecutar($gestion->solicitar(automatico: true), $servicio);
            } elseif ($config && $mensual) {
                if (! $gestion->locales() && ! $externo) {
                    continue;
                }
                $correcto = $gestion->ejecutar($gestion->solicitar(automatico: true, mensual: true), $servicio);
            } else {
                $correcto = $this->call('inventario:mantenimiento', $opciones) === 0;
            }
            if (! $correcto) {
                $estado = 1;
                if ($config) {
                    Cache::put($clave, $periodo, $ahora->copy()->addHour());
                }

                continue;
            }
            Cache::put($clave, $periodo, $ahora->copy()->addDays($mensual ? 32 : 2));
        }

        return $estado;
    });

    return $resultado === false ? 0 : $resultado;
})->purpose('Ejecutar tareas vencidas del día y la verificación pendiente del mes sin duplicar ejecuciones');

if (app()->isProduction()) {
    Schedule::command('inventario:pendientes')->everyMinute()
        ->before(static fn () => Cache::put(GestionRespaldos::ACTIVIDAD, true, now()->addMinutes(5)));
}
Schedule::command('alertas:generar')->everyFifteenMinutes()->withoutOverlapping();
DevCommands::artisan('schedule:work', 'scheduler');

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
