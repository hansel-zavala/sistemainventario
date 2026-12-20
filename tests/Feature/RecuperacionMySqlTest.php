<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Administracion\Respaldos\RecuperacionInventario;
use App\Services\Administracion\Respaldos\RespaldoInventario;
use App\Services\Administracion\Respaldos\RestaurarDatosInventario;
use Illuminate\Database\Connection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class RecuperacionMySqlTest extends TestCase
{
    public function test_recupera_en_mysql_aislado_y_revierte_si_falla_la_confirmacion_final(): void
    {
        if (getenv('INVENTARIO_PRUEBAS_RECUPERACION') !== '1' || ! getenv('INVENTARIO_MYSQL_PRUEBA_CLAVE')) {
            $this->markTestSkipped('Requiere un servidor MySQL desechable en 127.0.0.1:52976.');
        }
        Artisan::all();
        $lector = DB::connection('lectura');
        $this->assertNotSame(52976, (int) $lector->scalar('SELECT @@port'));
        $config = [
            'host' => '127.0.0.1', 'port' => 52976, 'database' => 'mysql', 'url' => null, 'unix_socket' => '',
            'username' => 'root', 'password' => getenv('INVENTARIO_MYSQL_PRUEBA_CLAVE'),
        ] + config('database.connections.mysql');
        $admin = DB::build(['name' => 'aislada'] + $config);
        $this->assertSame(52976, (int) $admin->scalar('SELECT @@port'));
        $this->assertStringContainsString('prueba-recuperacion-52976', $admin->scalar('SELECT @@datadir'));
        $base = 'recuperacion_'.bin2hex(random_bytes(8));
        $ruta = sys_get_temp_dir().'/'.$base;
        mkdir($ruta.'/framework', 0700, true);
        mkdir($ruta.'/claves', 0700);
        $this->app->useStoragePath($ruta);
        config(['database.inventario_claves' => $ruta.'/claves', 'database.respaldo_alerta' => null,
            'database.respaldo_externo' => null, 'cache.default' => 'array', 'session.driver' => 'array',
            'mail.default' => 'array', 'app.maintenance.driver' => 'file']);
        $admin->statement("CREATE DATABASE `$base`");
        try {
            foreach (['mysql', 'backup', 'migraciones'] as $perfil) {
                $conexion = DB::build(['name' => $perfil, 'database' => $base] + $config);
                $this->assertSame($base, $conexion->scalar('SELECT DATABASE()'));
            }
            $this->assertSame($base, DB::scalar('SELECT DATABASE()'));
            $tablas = $lector->table('information_schema.tables')->where('table_schema', $lector->getDatabaseName())
                ->where('table_type', 'BASE TABLE')->pluck('TABLE_NAME');
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
            foreach ($tablas as $tabla) {
                $this->assertMatchesRegularExpression('/^[A-Za-z0-9_]+$/D', $tabla);
                DB::statement($lector->selectOne("SHOW CREATE TABLE `$tabla`")->{'Create Table'});
            }
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
            DB::table('configuracion_respaldos')->insert(['id' => 1, 'automatico' => false]);
            $this->artisan('inventario:clave-respaldo')->assertSuccessful();
            $actor = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create();
            $this->post(route('login.store'), ['email' => $actor->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
            DB::table('marcas')->insert(['nombre' => 'Original', 'creado_por' => $actor->id]);
            $respaldo = app(RespaldoInventario::class);
            $archivo = $respaldo->generar(true);
            DB::table('marcas')->update(['nombre' => 'Posterior']);
            $respaldo->inspeccionar($archivo, function (Connection $copia): void {
                $motor = app(RestaurarDatosInventario::class);
                $destino = DB::connection('migraciones');
                try {
                    $motor->aplicar($copia, $destino, $motor->estado($destino), function (): void {
                        $this->assertSame('Original', DB::table('marcas')->value('nombre'));
                        throw new RuntimeException('Fallo de prueba');
                    });
                    $this->fail('Faltó revertir la operación.');
                } catch (RuntimeException $error) {
                    $this->assertSame('Fallo de prueba', $error->getMessage());
                }
            });
            $this->assertSame('Posterior', DB::table('marcas')->value('nombre'));
            $flujo = app(RecuperacionInventario::class);
            $this->post(route('administracion.configuracion.respaldos.analizar'), [
                'archivo' => UploadedFile::fake()->createWithContent('copia.sql.enc', file_get_contents($archivo)),
            ])->assertRedirect(route('administracion.configuracion.respaldos'));
            $token = session('recuperacion');
            $vista = $flujo->vista($token, $actor);
            $this->assertSame(1, $vista['filas']['marcas']);
            $this->assertSame('Posterior', DB::table('marcas')->value('nombre'));
            $datos = ['confirmacion' => 'RESTAURAR', 'analisis' => $vista['id']];
            $this->get(route('administracion.configuracion.respaldos'))->assertOk()->assertSee('Copia verificada');
            $url = route('administracion.configuracion.respaldos.restaurar');
            $this->post($url, $datos + ['password' => 'incorrecta'])->assertRedirect()->assertSessionHasErrors('password');
            $this->assertDatabaseMissing('historial_respaldos', ['operacion' => 'restaurar']);
            $this->post($url, $datos + ['password' => 'password'])->assertRedirect(route('administracion.configuracion.respaldos'));
            $this->assertNull($flujo->vista($token, $actor));
            $id = DB::table('historial_respaldos')->where('operacion', 'restaurar')->value('id');
            $this->assertDatabaseHas('historial_respaldos', ['id' => $id, 'estado' => 'completado']);
            $this->assertFalse(app()->isDownForMaintenance());
            $this->assertSame('Original', DB::table('marcas')->value('nombre'));
            $this->assertDatabaseHas('auditorias', ['accion' => 'restauracion_completada']);
            $this->assertDatabaseHas('auditorias', ['accion' => 'recuperacion_denegada']);
            $preventivo = DB::table('historial_respaldos')->where('origen', 'preventivo')->value('archivo');
            $respaldo->inspeccionar(storage_path('app/private/inventario/'.$preventivo), function (Connection $copia): void {
                $this->assertSame('Posterior', $copia->table('marcas')->value('nombre'));
            });
        } finally {
            $admin->statement("DROP DATABASE `$base`");
            File::deleteDirectory($ruta);
        }
    }
}
