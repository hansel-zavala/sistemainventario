<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Catalogos\Categorias\Index as Categorias;
use App\Livewire\Inventario\Equipos\Index as Equipos;
use App\Livewire\Movimientos\Entradas\Index as Entradas;
use App\Livewire\Taller\Ingresos\Formulario;
use App\Models\Categoria;
use App\Models\Equipo;
use App\Models\User;
use App\Services\Administracion\Permisos\AdministrarPermisos;
use App\Services\Administracion\Permisos\CatalogoPermisos;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class IntegracionPermisosTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** @return array<string, mixed> */
    protected function migrateFreshUsing(): array
    {
        return ['--realpath' => true, '--path' => array_values(array_filter(
            glob(database_path('migrations/*.php')),
            fn (string $path): bool => ! str_contains($path, '082647_upgrade_prestamos'),
        ))];
    }

    private function tecnico(): User
    {
        $this->seed(PermissionSeeder::class);

        return User::factory()->create(['activo' => true])->assignRole(User::ROL_TECNICO);
    }

    public function test_solo_el_tecnico_con_permiso_individual_puede_crear_y_el_restablecimiento_revoca_la_accion(): void
    {
        $responsable = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create();
        $autorizado = User::factory()->conRol()->create();
        $otro = User::factory()->conRol()->create();
        $permiso = 'catalogos.categorias.crear';
        $servicio = app(AdministrarPermisos::class);
        $this->actingAs($responsable);
        $servicio->actualizarRol(User::ROL_TECNICO, [], [$permiso]);
        $servicio->actualizarUsuario($autorizado->id, [$permiso], []);

        Livewire::actingAs($autorizado->fresh())->test(Categorias::class)
            ->assertSeeHtml('wire:click="crearCategoria"')
            ->call('crearCategoria')->set('nombre', 'Categoría permitida')->set('aplicaA', 'insumo')
            ->call('guardarCategoria')->assertHasNoErrors();
        $this->assertDatabaseHas('categorias', ['nombre' => 'Categoría permitida', 'creado_por' => $autorizado->id]);

        Livewire::actingAs($otro->fresh())->test(Categorias::class)
            ->assertOk()->assertDontSeeHtml('wire:click="crearCategoria"')
            ->set('nombre', 'Categoría denegada')->set('aplicaA', 'insumo')
            ->call('guardarCategoria')->assertForbidden();
        $this->assertDatabaseMissing('categorias', ['nombre' => 'Categoría denegada']);

        $this->actingAs($responsable);
        $servicio->restablecerUsuario($autorizado->id);
        Livewire::actingAs($autorizado->fresh())->test(Categorias::class)
            ->assertOk()->assertDontSeeHtml('wire:click="crearCategoria"')
            ->call('crearCategoria')->assertForbidden();
    }

    public function test_retirar_el_permiso_individual_bloquea_la_url_de_exportacion_ya_conocida(): void
    {
        $responsable = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create();
        $tecnico = User::factory()->conRol()->create();
        $permiso = 'inventario.equipos.exportar';
        $servicio = app(AdministrarPermisos::class);
        $this->actingAs($responsable);
        $servicio->actualizarRol(User::ROL_TECNICO, [], [$permiso]);
        $servicio->actualizarUsuario($tecnico->id, [$permiso], []);
        $url = route($permiso, ['format' => 'csv', 'columns' => ['numero_inventario']]);

        $this->actingAsGuest();
        $this->post(route('login.store'), ['email' => $tecnico->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->get($url)->assertOk()->assertDownload();

        $this->actingAs($responsable);
        $servicio->actualizarUsuario($tecnico->id, [], [$permiso]);
        $this->actingAs($tecnico->fresh())->get($url)->assertForbidden();
        $this->get(route('inventario.equipos'))->assertOk()->assertDontSee('Exportar');
    }

    public function test_retirar_dashboard_oculta_el_enlace_y_bloquea_la_url(): void
    {
        $user = $this->tecnico();
        Role::findByName(User::ROL_TECNICO)->revokePermissionTo('dashboard.ver');
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('perfil.show'));
        $this->get(route('perfil.show'))->assertOk()->assertDontSee('data-tooltip="Dashboard"', false);
        $this->get(route('dashboard'))->assertForbidden();
        $user->givePermissionTo('dashboard.ver');
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk();
    }

    public function test_listados_y_exportaciones_sin_acceso_y_con_acceso(): void
    {
        $user = $this->tecnico();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $rol = Role::findByName(User::ROL_TECNICO);
        $rol->syncPermissions([]);
        $this->actingAs($user->fresh());
        $rutas = [];
        foreach (app('router')->getRoutes() as $route) {
            foreach ($route->middleware() as $middleware) {
                if (! str_starts_with($middleware, 'can:') || $middleware === 'can:acceder-taller') {
                    continue;
                }
                $clave = substr($middleware, 4);
                $this->assertArrayHasKey($clave, CatalogoPermisos::todos());
                if ($route->parameterNames() === [] && $route->getName() !== 'taller.ingresos.nuevo') {
                    $this->get(route($route->getName()))->assertForbidden();
                    if (str_ends_with($clave, '.ver') && in_array($clave, CatalogoPermisos::asignables(User::ROL_TECNICO), true)) {
                        $rutas[] = $route->getName();
                    }
                }
            }
        }
        $this->assertContains('inventario.equipos', $rutas);
        $rol->syncPermissions(CatalogoPermisos::asignables(User::ROL_TECNICO));
        $this->actingAs($user->fresh());
        foreach ($rutas as $ruta) {
            if ($ruta === 'administracion.configuracion.preferencias-reportes') {
                $this->get(route($ruta))->assertForbidden();

                continue;
            }

            $this->get(route($ruta))->assertOk();
        }
    }

    public function test_consultar_no_autoriza_escritura_ni_exportacion(): void
    {
        $user = $this->tecnico();
        Role::findByName(User::ROL_TECNICO)->syncPermissions(['inventario.equipos.ver', 'movimientos.entradas.ver', 'taller.ingresos.ver']);
        Livewire::actingAs($user->fresh())->test(Equipos::class)->assertOk()
            ->assertDontSee('wire:click="crearEquipo"', false)->assertDontSee('Exportar')
            ->call('guardarEquipo')->assertForbidden();
        Livewire::test(Entradas::class)->call('guardarEntrada')->assertForbidden();
        Livewire::test(Formulario::class)->assertForbidden();
    }

    public function test_detalle_sin_historial_no_expone_movimientos_ni_edicion(): void
    {
        $user = $this->tecnico();
        Role::findByName(User::ROL_TECNICO)->syncPermissions(['inventario.equipos.ver', 'inventario.equipos.detalle']);
        $equipo = Equipo::factory()->create(['creado_por' => $user->id]);

        Livewire::actingAs($user->fresh())->test(Equipos::class)
            ->assertDontSee('editarEquipo(', false)->assertDontSee('cambiarEstado(', false)
            ->call('verEquipo', $equipo->id)->assertSee($equipo->numero_inventario)
            ->assertDontSee('Ver movimientos')->assertDontSee('Historial técnico')
            ->call('cambiarEstado', $equipo->id, true)->assertForbidden();
        $this->assertTrue($equipo->fresh()->activo);
    }

    public function test_editar_el_nombre_no_permite_desactivar_desde_el_formulario(): void
    {
        $user = $this->tecnico();
        Role::findByName(User::ROL_TECNICO)->revokePermissionTo('catalogos.categorias.desactivar');
        $categoria = Categoria::factory()->create(['creado_por' => $user->id]);

        Livewire::actingAs($user->fresh())->test(Categorias::class)
            ->call('editarCategoria', $categoria->id)
            ->set('activoCategoria', false)->call('guardarCategoria')->assertForbidden();
        $this->assertTrue($categoria->fresh()->activo);
    }

    public function test_revocar_el_acceso_impide_guardar_un_formulario_abierto(): void
    {
        $user = $this->tecnico();
        $form = Livewire::actingAs($user)->test(Categorias::class)
            ->call('crearCategoria')->set('nombre', 'Sin autorización');
        Role::findByName(User::ROL_TECNICO)->revokePermissionTo('catalogos.categorias.crear');
        $this->actingAs($user->fresh());

        $form->call('guardarCategoria')->assertForbidden();
        $this->assertDatabaseMissing('categorias', ['nombre' => 'Sin autorización']);
    }
}
