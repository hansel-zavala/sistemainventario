<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Dashboard\RegistroWidgets;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardTest extends TestCase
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

    public function test_la_ruta_solo_entrega_las_fuentes_autorizadas_aunque_se_manipule_la_url(): void
    {
        $usuario = User::factory()->conRol()->create();
        Role::findByName(User::ROL_TECNICO)->syncPermissions(['dashboard.ver', 'inventario.insumos.ver']);
        $this->withoutVite();
        $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $widgets = $this->get(route('dashboard', ['widgets' => ['administracion' => true]]))
            ->assertOk()->viewData('widgets');

        $this->assertSame(['inventario', 'seguimiento', 'alertas'], array_keys($widgets));
        foreach ($widgets as $widget) {
            $this->assertSame(['insumos'], $widget['fuentes']);
        }
    }

    public function test_los_permisos_individuales_cambian_el_grafico_y_las_acciones_del_mismo_rol(): void
    {
        $primero = User::factory()->conRol()->create();
        $segundo = User::factory()->conRol()->create();
        Role::findByName(User::ROL_TECNICO)->syncPermissions(['dashboard.ver', 'movimientos.entradas.ver']);
        $primero->givePermissionTo(['movimientos.salidas.ver', 'movimientos.entradas.registrar', 'usuarios.ver']);
        $registro = app(RegistroWidgets::class);

        $widgets = $registro->disponibles($primero->fresh());

        $this->assertSame(['movimientos', 'accesos'], array_keys($widgets));
        $this->assertSame(['entrada'], $widgets['accesos']['fuentes']);
        $this->assertSame([], $registro->disponibles($segundo->fresh()));

        $primero->revokePermissionTo('movimientos.salidas.ver');
        $this->assertSame(['accesos'], array_keys($registro->disponibles($primero->fresh())));
    }

    public function test_el_resumen_administrativo_respeta_el_permiso_de_auditoria(): void
    {
        $usuario = User::factory()->conRol(User::ROL_ADMINISTRADOR)->create();
        Role::findByName(User::ROL_ADMINISTRADOR)->syncPermissions(['dashboard.ver', 'usuarios.ver']);

        $widgets = app(RegistroWidgets::class)->disponibles($usuario->fresh());

        $this->assertSame(['usuarios'], $widgets['administracion']['fuentes']);
    }

    public function test_solo_los_dos_graficos_historicos_dependen_del_periodo(): void
    {
        $usuario = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create();

        $widgets = app(RegistroWidgets::class)->disponibles($usuario);

        $this->assertCount(10, $widgets);
        $this->assertSame(['movimientos', 'prestamos'], array_keys(array_filter(
            $widgets, static fn (array $widget): bool => $widget['usa_periodo'],
        )));
    }

    public function test_el_orden_y_la_visibilidad_obligatoria_respetan_las_fuentes_y_la_habilitacion(): void
    {
        $usuario = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create();
        config([
            'dashboard.widgets.inventario.visible' => false,
            'dashboard.widgets.seguimiento.fuentes' => ['desconocida'],
            'dashboard.widgets.taller.habilitado' => false,
            'dashboard.widgets.taller.obligatorio' => true,
            'dashboard.widgets.alertas.visible' => false,
            'dashboard.widgets.alertas.obligatorio' => true,
            'dashboard.widgets.alertas.orden' => 1,
        ]);

        $widgets = app(RegistroWidgets::class)->disponibles($usuario);

        $this->assertSame(['alertas', 'movimientos', 'disponibilidad', 'prestamos', 'accesos', 'actividad', 'administracion'], array_keys($widgets));
    }
}
