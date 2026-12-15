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

    public function test_las_preferencias_reordenan_el_panel_sin_modificar_los_valores_predeterminados(): void
    {
        $usuario = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create();
        $registro = app(RegistroWidgets::class);
        $original = $registro->para($usuario);

        $panel = $registro->resolver($usuario, [
            'widgets' => [
                'alertas' => ['orden' => 0],
                'inventario' => ['visible' => false],
                'prestamos' => ['orden' => 25],
                'disponibilidad' => ['visible' => false],
            ],
            'periodo' => 'mes', 'grafico_movimientos' => 'lineas', 'limite_actividad' => 8,
            'accesos' => ['reporte', 'entrada', 'reporte', 'desconocido'],
        ]);

        $this->assertSame(['alertas', 'seguimiento', 'graficos', 'accesos', 'actividad', 'administracion'], $panel['secciones']);
        $this->assertSame(['prestamos', 'movimientos'], array_keys($panel['historicos']));
        $this->assertSame(3, $panel['actuales']['taller']['posicion']);
        $this->assertSame(['reporte', 'entrada'], $panel['widgets']['accesos']['fuentes']);
        $this->assertSame('mes', $panel['periodo']);
        $this->assertSame('lineas', $panel['grafico_movimientos']);
        $this->assertSame(8, $panel['limite_actividad']);
        $this->assertSame($original, $registro->resolver($usuario, []));
        $this->assertSame($original, $registro->resolver($usuario, [
            'periodo' => 'otro', 'grafico_movimientos' => [], 'limite_actividad' => 1000,
            'accesos' => ['inexistente'], 'widgets' => ['inventario' => ['visible' => 'false', 'orden' => -1]],
        ]));
    }

    public function test_las_preferencias_no_conceden_permisos_ni_sustituyen_la_configuracion_protegida(): void
    {
        $usuario = User::factory()->conRol()->create();
        Role::findByName(User::ROL_TECNICO)->syncPermissions(['dashboard.ver', 'inventario.insumos.ver', 'movimientos.entradas.registrar']);
        config([
            'dashboard.widgets.alertas.obligatorio' => true,
            'dashboard.widgets.inventario.personalizable' => false,
            'dashboard.widgets.seguimiento.habilitado' => false,
        ]);

        $registro = app(RegistroWidgets::class);
        $this->assertArrayNotHasKey('accesos', $registro->resolver($usuario->fresh(), ['accesos' => ['entrada']])['widgets']);
        $usuario->givePermissionTo('movimientos.entradas.ver');

        $panel = $registro->resolver($usuario->fresh(), [
            'widgets' => [
                'inventario' => ['visible' => false, 'orden' => 99],
                'administracion' => ['visible' => true, 'fuentes' => ['insumos']],
                'seguimiento' => ['habilitado' => true, 'visible' => true],
                'alertas' => ['visible' => false, 'componente' => 'otro'],
            ],
            'accesos' => ['salida', 'entrada', 'reporte'],
        ]);

        $this->assertSame(['inventario', 'alertas', 'accesos'], $panel['secciones']);
        $this->assertTrue($panel['widgets']['alertas']['visible']);
        $this->assertSame('dashboard.widgets.alertas', $panel['widgets']['alertas']['componente']);
        $this->assertSame(['entrada'], $panel['widgets']['accesos']['fuentes']);
    }
}
