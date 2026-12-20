<?php

namespace Tests\Feature;

use App\Livewire\Administracion\Configuracion\Respaldos;
use App\Models\User;
use App\Services\Administracion\Respaldos\CarpetasRespaldo;
use App\Services\Administracion\Respaldos\GestionRespaldos;
use App\Services\Administracion\Respaldos\RespaldoInventario;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class RespaldosTest extends TestCase
{
    use LazilyRefreshDatabase;

    private string $ruta;

    private User $admin;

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
        $this->ruta = sys_get_temp_dir().'/inv-'.bin2hex(random_bytes(10));
        mkdir($this->ruta.'/externa/copias', 0700, true);
        mkdir($this->ruta.'/app/private/inventario', 0700, true);
        $this->app->useStoragePath($this->ruta);
        config(['database.carpetas_respaldos' => [$this->ruta.'/externa'], 'database.inventario_claves' => null]);
        $this->seed(PermissionSeeder::class);
        $this->admin = User::factory()->create(['activo' => true])->assignRole(User::ROL_SUPERADMINISTRADOR);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->ruta);
        parent::tearDown();
    }

    public function test_restringe_el_panel_al_superadministrador_activo(): void
    {
        $otro = User::factory()->create(['activo' => true])->assignRole(User::ROL_ADMINISTRADOR);
        Livewire::actingAs($otro)->test(Respaldos::class)->assertForbidden();
        $this->admin->update(['activo' => false]);
        Livewire::actingAs($this->admin)->test(Respaldos::class)->assertForbidden();
    }

    public function test_explora_prueba_y_persiste_la_carpeta_y_los_interruptores(): void
    {
        $this->app['env'] = 'production';
        Livewire::test(Respaldos::class)->assertSee('Historial de respaldos')->assertSee('No se detectó actividad')
            ->set('externo', true)->call('guardar')->assertHasErrors('carpeta')
            ->call('explorar')->call('explorar', 0)->call('explorar', 0)->call('elegir')->call('probar')
            ->set('hora', '23:25')->set('correo', 'avisos@example.org')->set('automatico', false)
            ->call('guardar')->assertHasNoErrors();
        $this->assertDatabaseHas('configuracion_respaldos', [
            'automatico' => false, 'hora' => '23:25', 'externo' => true, 'carpeta' => realpath($this->ruta.'/externa/copias'),
        ]);
        $this->assertDatabaseHas('auditorias', ['accion' => 'configurar_respaldos', 'usuario_id' => $this->admin->id]);
        $this->assertEmpty(File::files($this->ruta.'/externa/copias', true));
        Livewire::test(Respaldos::class)->assertSee('Manual')->set('correo', 'incorrecto')->set('hora', '25:30')
            ->call('guardar')->assertHasErrors(['hora', 'correo']);
    }

    public function test_no_permite_salir_de_las_raices(): void
    {
        $this->expectException(ValidationException::class);
        app(CarpetasRespaldo::class)->probar($this->ruta.'/externa/..');
    }

    public function test_explora_carpetas_con_corchetes_sin_interpretar_patrones(): void
    {
        $ruta = $this->ruta.'/externa/[2026]';
        mkdir($ruta.'/Diciembre', 0700, true);
        $this->assertSame([realpath($ruta.'/Diciembre')], app(CarpetasRespaldo::class)->listar($ruta));
    }

    public function test_programa_a_la_hora_guardada_una_vez_y_conserva_la_copia_si_falla_el_destino(): void
    {
        $this->app['env'] = 'production';
        $this->travelTo(now()->setTime(1, 10));
        Livewire::test(Respaldos::class)->set('hora', '01:15')->set('correo', null)
            ->set('externo', true)->call('explorar')->call('explorar', 0)->call('elegir')->call('guardar')->assertHasNoErrors();
        File::deleteDirectory($this->ruta.'/externa');
        $ruta = storage_path('app/private/inventario/inventario-20261217-011500-'.str_repeat('b', 24).'.sql.enc');
        $this->mock(RespaldoInventario::class)->shouldReceive('generar')->once()->andReturnUsing(function () use ($ruta): string {
            file_put_contents($ruta, 'cifrado');

            return $ruta;
        });
        $this->artisan('inventario:pendientes')->assertSuccessful();
        $this->assertDatabaseCount('historial_respaldos', 0);
        $this->travel(5)->minutes();
        $this->artisan('inventario:pendientes')->assertFailed();
        $this->artisan('inventario:pendientes')->assertSuccessful();
        $this->assertFileExists($ruta);
        $this->assertDatabaseCount('historial_respaldos', 1);
        $this->assertDatabaseHas('historial_respaldos', ['estado' => 'parcial', 'origen' => 'automático']);
    }

    public function test_el_modo_manual_omite_la_hora_automatica(): void
    {
        $this->app['env'] = 'production';
        $this->travelTo(now()->setTime(2, 30));
        Livewire::test(Respaldos::class)->set('automatico', false)->call('guardar')->assertHasNoErrors();
        $this->artisan('inventario:pendientes')->assertSuccessful();
        $this->assertDatabaseCount('historial_respaldos', 0);
    }

    public function test_procesa_solicitudes_manuales_sin_duplicar_y_verifica_el_archivo(): void
    {
        $this->withoutDefer();
        $this->travelTo(now()->setTime(1, 30));
        $ruta = storage_path('app/private/inventario/inventario-20261217-020500-'.str_repeat('a', 24).'.sql.enc');
        $mock = $this->mock(RespaldoInventario::class);
        $mock->shouldReceive('generar')->once()->with(true)->andReturnUsing(function () use ($ruta): string {
            file_put_contents($ruta, 'cifrado');

            return $ruta;
        });
        $mock->shouldReceive('recuperar')->once()->with($ruta, false)->andReturn($ruta);
        Livewire::test(Respaldos::class)->assertSee('Modo manual')->assertDontSee('Respaldos automáticos')->call('generar');
        $this->assertDatabaseHas('historial_respaldos', ['operacion' => 'generar', 'estado' => 'completado']);
        $id = DB::table(GestionRespaldos::HISTORIAL)->value('id');
        Livewire::test(Respaldos::class)->assertSee('Descargar')->call('verificar', $id);
        $this->assertDatabaseHas('historial_respaldos', ['operacion' => 'verificar', 'estado' => 'completado']);
        $this->assertDatabaseCount('historial_respaldos', 2);
        auth()->logout();
        $this->post(route('login.store'), ['email' => $this->admin->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->get(route('administracion.configuracion.respaldos'))->assertOk();
        $this->get(route('administracion.configuracion.respaldos.descargar', $id))->assertOk()->assertDownload(basename($ruta));
        $this->assertDatabaseHas('auditorias', ['accion' => 'descargar_respaldo']);
    }

    public function test_en_local_no_se_programan_respaldos_y_se_respetan_los_ajustes_de_produccion(): void
    {
        $this->app['env'] = 'local';
        $this->travelTo(now()->setTime(12, 30));
        Livewire::test(Respaldos::class)->set('hora', '08:30')->set('automatico', false)->call('guardar');
        $this->assertDatabaseHas('configuracion_respaldos', ['automatico' => true, 'hora' => '02:05']);
        $this->artisan('inventario:pendientes')->assertSuccessful();
        $this->assertDatabaseCount('historial_respaldos', 0);
        app(GestionRespaldos::class)->solicitar();
        Livewire::test(Respaldos::class)->call('generar')->assertHasErrors('operacion');
        $this->travel(11)->minutes();
        Livewire::test(Respaldos::class)->assertSee('La solicitud caducó');
        $this->assertDatabaseHas('historial_respaldos', ['estado' => 'error']);
    }
}
