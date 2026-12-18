<?php

use App\Models\User;
use App\Services\AccesosMySql;
use App\Services\AlertasAutomaticas;
use App\Services\DiagnosticoInventario;
use App\Services\ProteccionAuditorias;
use App\Services\ProtegerSuperadministrador;
use App\Services\RegistrarAuditoria;
use App\Services\RespaldoInventario;
use Illuminate\Foundation\DevCommands;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Spatie\Permission\Models\Role;

app(AccesosMySql::class)->registrarConexiones();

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
