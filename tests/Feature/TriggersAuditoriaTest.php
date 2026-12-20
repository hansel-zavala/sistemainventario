<?php

namespace Tests\Feature;

use App\Services\Administracion\Auditorias\ProteccionAuditorias;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class TriggersAuditoriaTest extends TestCase
{
    public function test_no_solicita_credenciales_fuera_de_mysql_local(): void
    {
        config(['database.connections.mysql.host' => 'servidor-remoto']);
        $this->artisan('inventario:proteger-auditorias')->assertFailed();
    }

    public function test_detecta_una_proteccion_incompleta_antes_de_publicar_el_respaldo(): void
    {
        $registro = (object) [
            'nombre' => 'trg_auditorias_before_update', 'evento' => 'UPDATE',
            'momento' => 'BEFORE', 'cuerpo' => ProteccionAuditorias::BLOQUEO,
        ];
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('trg_auditorias_before_delete');
        ProteccionAuditorias::validarDefiniciones([$registro]);
    }

    public function test_instala_revierte_y_restaura_los_triggers_en_mysql_aislado(): void
    {
        if (getenv('INVENTARIO_PRUEBAS_TRIGGERS') !== '1') {
            $this->markTestSkipped('Requiere una instancia MySQL de pruebas con permisos para crear triggers.');
        }

        $admin = DB::connection('mysql');
        Artisan::all();
        $this->assertSame('127.0.0.1', $admin->getConfig('host'));
        $this->assertSame('prueba_auditorias', $admin->scalar('SELECT DATABASE()'));
        $this->assertNotSame(3306, (int) $admin->scalar('SELECT @@port'));
        $copia = 'prueba_triggers_'.bin2hex(random_bytes(8));
        $admin->statement("CREATE DATABASE `$copia`");
        try {
            config(['database.connections.mysql.database' => $copia]);
            config(['database.connections.backup.database' => $copia]);
            DB::purge('mysql');
            $this->assertSame($copia, DB::scalar('SELECT DATABASE()'));
            DB::statement('CREATE TABLE migrations (id INT AUTO_INCREMENT PRIMARY KEY, migration VARCHAR(255), batch INT)');
            DB::statement('CREATE TABLE auditorias (id INT AUTO_INCREMENT PRIMARY KEY, accion VARCHAR(30))');
            DB::table('auditorias')->insert(['accion' => 'previa']);

            $this->artisan('inventario:proteger-auditorias')
                ->expectsQuestion('Contraseña de root de MySQL', config('database.connections.mysql.password'))
                ->assertSuccessful();
            $this->assertTrue(DB::table('migrations')->where('migration', ProteccionAuditorias::MIGRACION)->exists());
            $this->assertTrue(DB::table('auditorias')->insert(['accion' => 'nueva']));
            $this->comprobarBloqueos();

            $migracion = require database_path('migrations/'.ProteccionAuditorias::MIGRACION.'.php');
            $migracion->down();
            $this->assertSame(1, DB::table('auditorias')->where('id', 2)->update(['accion' => 'cambio']));
            $this->assertSame(1, DB::table('auditorias')->where('id', 2)->delete());

            foreach (explode(';', trim(ProteccionAuditorias::sqlRespaldo(), ";\n")) as $sql) {
                DB::unprepared($sql);
            }
            ProteccionAuditorias::verificar();
            $this->comprobarBloqueos();
        } finally {
            DB::purge('mysql');
            DB::purge('backup');
            config(['database.connections.mysql.database' => 'prueba_auditorias']);
            DB::statement("DROP DATABASE `$copia`");
        }
    }

    private function comprobarBloqueos(): void
    {
        foreach (["UPDATE auditorias SET accion='modificada' WHERE id=1", 'DELETE FROM auditorias WHERE id=1'] as $sql) {
            try {
                DB::statement($sql);
                $this->fail('Se permitió alterar una auditoría.');
            } catch (QueryException $error) {
                $this->assertSame('45000', $error->errorInfo[0]);
                $this->assertSame(1644, $error->errorInfo[1]);
            }
        }
        $this->assertSame('previa', DB::table('auditorias')->where('id', 1)->value('accion'));
    }
}
