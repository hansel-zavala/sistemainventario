<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Administracion\Respaldos\GestionRespaldos;
use App\Services\Administracion\Respaldos\MantenimientoInventario;
use App\Services\Administracion\Respaldos\RecuperacionInventario;
use App\Services\Administracion\Respaldos\RespaldoInventario;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class RecuperacionInventarioTest extends TestCase
{
    use LazilyRefreshDatabase;

    private string $ruta;

    protected function migrateFreshUsing(): array
    {
        return ['--realpath' => true, '--path' => array_values(array_filter(
            glob(database_path('migrations/*.php')),
            fn (string $path): bool => ! str_contains($path, '082647_upgrade_prestamos'),
        ))];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->ruta = sys_get_temp_dir().'/recuperacion-'.bin2hex(random_bytes(12));
        mkdir($this->ruta, 0700);
        $this->app->useStoragePath($this->ruta);
        $this->seed(PermissionSeeder::class);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->ruta);
        parent::tearDown();
    }

    private function entrar(string $rol): User
    {
        $user = User::factory()->create(['activo' => true])->assignRole($rol);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect();

        return $user;
    }

    public function test_un_administrador_no_puede_analizar_ni_restaurar(): void
    {
        $this->entrar(User::ROL_ADMINISTRADOR);
        foreach (['analizar', 'restaurar'] as $accion) {
            $this->post(route('administracion.configuracion.respaldos.'.$accion))->assertForbidden();
        }
        $this->assertDatabaseCount('historial_respaldos', 0);
    }

    public function test_rechaza_sql_plano_y_no_acepta_restaurar_sin_analisis(): void
    {
        $this->entrar(User::ROL_SUPERADMINISTRADOR);
        $this->post(route('administracion.configuracion.respaldos.analizar'), [
            'archivo' => UploadedFile::fake()->create('original.sql', 1),
        ])->assertSessionHasErrors('archivo');
        $this->post(route('administracion.configuracion.respaldos.restaurar'), [
            'password' => 'password', 'confirmacion' => 'RESTAURAR', 'analisis' => 1,
        ])->assertSessionHasErrors('recuperacion');
        $this->assertDatabaseCount('historial_respaldos', 0);
    }

    public function test_no_procesa_un_archivo_cambiado_despues_de_la_carga(): void
    {
        $this->entrar(User::ROL_SUPERADMINISTRADOR);
        app(RecuperacionInventario::class)->subir(UploadedFile::fake()->createWithContent('original.sql.enc', 'original'), auth()->user());
        $registro = DB::table('historial_respaldos')->first();
        $archivo = $this->ruta.'/app/private/recuperacion/'.$registro->archivo.'.enc';
        file_put_contents($archivo, 'cambiado');
        $this->mock(RespaldoInventario::class)->shouldNotReceive('inspeccionar');
        $this->assertFalse(app(GestionRespaldos::class)->ejecutar($registro->id, app(MantenimientoInventario::class)));
        $this->assertDatabaseHas('historial_respaldos', ['estado' => 'error']);
        $this->assertDatabaseHas('auditorias', ['accion' => 'analizar_fallido']);
        $this->assertFileDoesNotExist($archivo);
    }

    public function test_limpia_las_cargas_caducadas_y_respeta_otros_archivos(): void
    {
        $actor = $this->entrar(User::ROL_SUPERADMINISTRADOR);
        $servicio = app(RecuperacionInventario::class);
        $token = $servicio->subir(UploadedFile::fake()->create('prueba.sql.enc', 4), $actor);
        $base = $this->ruta.'/app/private/recuperacion/';
        file_put_contents($base.'otro.enc', 'no borrar');
        $this->travel(2)->hours();
        $servicio->limpiar();
        $this->assertFileDoesNotExist($base.$token.'.enc');
        $this->assertFileDoesNotExist($base.$token.'.meta');
        $this->assertFileExists($base.'otro.enc');
    }

    public function test_la_rotacion_no_elimina_el_preventivo_al_generar_otra_copia_el_mismo_dia(): void
    {
        $this->freezeTime();
        $ruta = storage_path('app/private/inventario');
        File::ensureDirectoryExists($ruta, 0700);
        $prefijo = 'inventario-'.now()->format('Ymd').'-';
        $preventivo = $prefijo.'010000-'.str_repeat('a', 24).'.sql.enc';
        $nuevo = $prefijo.'020000-'.str_repeat('b', 24).'.sql.enc';
        file_put_contents($ruta.'/'.$preventivo, 'preventivo');
        file_put_contents($ruta.'/'.$nuevo, 'nuevo');
        DB::table('historial_respaldos')->insert([
            'origen' => 'preventivo', 'operacion' => 'generar', 'estado' => 'completado',
            'archivo' => $preventivo, 'created_at' => now(),
        ]);
        config(['database.respaldo_externo' => null]);
        $this->mock(RespaldoInventario::class)->shouldReceive('generar')->once()->andReturn($ruta.'/'.$nuevo);
        app(MantenimientoInventario::class)->diario();
        $this->assertFileExists($ruta.'/'.$preventivo);
    }
}
