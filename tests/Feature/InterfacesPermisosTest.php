<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Administracion\Configuracion\Individuales;
use App\Livewire\Administracion\Configuracion\Roles;
use App\Models\User;
use App\Services\Administracion\Permisos\AdministrarPermisos;
use App\Services\Administracion\Permisos\CatalogoPermisos;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InterfacesPermisosTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const EXPORTAR = 'inventario.equipos.exportar';

    private const VER = 'inventario.equipos.ver';

    private User $superadmin;

    /** @return array<string, mixed> */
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
        $this->seed(PermissionSeeder::class);
        $this->superadmin = $this->cuenta(User::ROL_SUPERADMINISTRADOR);
    }

    private function cuenta(string $rol): User
    {
        return User::factory()->create(['activo' => true])->assignRole($rol);
    }

    private function entrar(User $actor): void
    {
        $this->post(route('login.store'), ['email' => $actor->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
    }

    public function test_configuracion_general_expone_las_pantallas_administrativas_y_apariencia_personal_no(): void
    {
        $this->entrar($this->superadmin);
        $taller = route('administracion.configuracion.taller');
        $this->get(route('administracion.configuracion'))->assertOk()
            ->assertSeeInOrder(['Apariencia', 'Encabezado de exportación', 'Permisos individuales', 'Roles y permisos'])
            ->assertSee('href="'.$taller.'"', false);
        $this->get(route('perfil.apariencia'))->assertOk()->assertDontSee('Roles y permisos')->assertDontSee('Permisos individuales')
            ->assertDontSee('href="'.$taller.'"', false);
        $this->get(route('administracion.configuracion.roles'))->assertOk()->assertSeeLivewire(Roles::class)->assertSee('Rol protegido');
        $this->get(route('administracion.configuracion.individuales'))->assertOk()->assertSeeLivewire(Individuales::class)->assertSee('No hay cuentas disponibles');
    }

    public function test_administrador_sin_delegacion_no_ve_los_enlaces_ni_puede_abrir_las_rutas(): void
    {
        $this->entrar($this->cuenta(User::ROL_ADMINISTRADOR));
        $this->get(route('administracion.configuracion'))->assertOk()->assertDontSee('Roles y permisos')->assertDontSee('Permisos individuales');
        $this->get(route('administracion.configuracion.roles'))->assertForbidden();
        $this->get(route('administracion.configuracion.individuales'))->assertForbidden();
    }

    public function test_edicion_por_grupo_respeta_la_busqueda_y_exige_confirmacion(): void
    {
        $tecnico = $this->cuenta(User::ROL_TECNICO);
        $editor = Livewire::actingAs($this->superadmin)->test(Roles::class)
            ->assertSeeHtml('role="switch"')
            ->call('seleccionarRol', User::ROL_TECNICO)
            ->set('modulo', 'inventario.equipos')
            ->set('buscar', 'imprimirlo')
            ->call('alternarGrupo', 'inventario.equipos')
            ->assertSet('cambios', [self::EXPORTAR => false])
            ->assertSee('Parcial')->call('cancelar')->assertSet('cambios', [])
            ->assertDispatched('toast', type: 'info', title: 'Cambios descartados')
            ->call('alternar', self::EXPORTAR)->call('revisar')
            ->assertSee('Usuarios afectados (1)')->assertSet('confirmacion', 'guardar')
            ->assertSeeHtml('aria-labelledby="permisos-title"')->assertNotDispatched('toast');
        $this->assertTrue($tecnico->fresh()->can(self::EXPORTAR));
        $editor->call('cerrarConfirmacion')->call('revisar')->call('confirmar')
            ->assertHasNoErrors()->assertSet('cambios', [])
            ->assertDispatched('toast', type: 'success', title: 'Cambios guardados', message: 'Se actualizaron los permisos del rol Técnico.');
        $this->assertFalse($tecnico->fresh()->can(self::EXPORTAR));
        $this->assertTrue($tecnico->fresh()->can(self::VER));
    }

    public function test_el_rol_protegido_y_los_permisos_heredados_rechazan_cambios(): void
    {
        $this->cuenta(User::ROL_TECNICO);
        Livewire::actingAs($this->superadmin)->test(Roles::class)
            ->call('seleccionarRol', User::ROL_SUPERADMINISTRADOR)
            ->assertDontSee('Guardar cambios')->call('alternarGrupo', 'inventario.equipos')->assertForbidden();
        Livewire::actingAs($this->superadmin)->test(Individuales::class)
            ->assertSee('Heredado del rol')->call('alternar', self::VER)->assertForbidden();
    }

    public function test_cancelar_el_aviso_conserva_el_borrador_y_los_permisos_dependientes(): void
    {
        Livewire::actingAs($this->superadmin)->test(Roles::class)
            ->call('alternar', self::EXPORTAR)
            ->call('alternar', self::VER)->assertSet('confirmacion', 'dependencias')
            ->assertSee('«Consultar» en Equipos tecnológicos')->assertSee('Ver detalle')
            ->assertSet('cambios', [self::EXPORTAR => false])
            ->call('cerrarConfirmacion')->assertSet('retiro', null)
            ->assertSet('cambios', [self::EXPORTAR => false])->assertHasNoErrors();

        $this->assertContains(self::VER, app(AdministrarPermisos::class)->consultarRol(User::ROL_ADMINISTRADOR)['habilitados']);
    }

    public function test_aceptar_incluye_dependencias_ocultas_y_de_taller_solo_al_guardar(): void
    {
        $servicio = app(AdministrarPermisos::class);
        $editor = Livewire::actingAs($this->superadmin)->test(Roles::class)
            ->set('modulo', 'inventario.equipos')->set('buscar', 'Consultar')
            ->call('alternar', self::VER)->assertSet('confirmacion', 'dependencias')
            ->assertSee('Dar de alta equipo')->assertSet('cambios', [])
            ->call('confirmar')->assertSet('confirmacion', '')->assertNotDispatched('toast', type: 'success')
            ->assertDispatched('toast', type: 'info', title: 'Selección actualizada')
            ->assertSet('cambios', fn (array $cambios): bool => isset($cambios[self::VER], $cambios[self::EXPORTAR], $cambios['inventario.equipos.historial'], $cambios['taller.ingresos.dar-alta-equipo']));

        $this->assertContains(self::VER, $servicio->consultarRol(User::ROL_ADMINISTRADOR)['habilitados']);
        $editor->call('revisar')->assertSet('confirmacion', 'guardar')
            ->call('confirmar')->assertHasNoErrors()->assertDispatched('toast', type: 'success');
        $actuales = $servicio->consultarRol(User::ROL_ADMINISTRADOR)['habilitados'];
        $this->assertNotContains(self::VER, $actuales);
        $this->assertNotContains('taller.ingresos.dar-alta-equipo', $actuales);
        $this->assertContains('taller.ingresos.ver', $actuales);
    }

    public function test_un_grupo_filtrado_no_omite_dependencias_y_rechaza_una_confirmacion_obsoleta(): void
    {
        $editor = Livewire::actingAs($this->superadmin)->test(Roles::class)
            ->set('buscar', 'inventario.equipos.detalle')->call('alternarGrupo', 'inventario.equipos')
            ->assertSet('retiro.dependientes', ['inventario.equipos.historial']);
        app(AdministrarPermisos::class)->actualizarRol(User::ROL_ADMINISTRADOR, [], [self::EXPORTAR]);
        $editor->call('confirmar')->assertDispatched('toast', type: 'warning')
            ->assertSet('cambios', [])->assertSet('retiro', null);
    }

    public function test_el_retiro_individual_conserva_los_permisos_heredados(): void
    {
        $usuario = $this->cuenta(User::ROL_TECNICO);
        $this->actingAs($this->superadmin);
        $directos = ['inventario.equipos.detalle', 'inventario.equipos.historial'];
        $servicio = app(AdministrarPermisos::class);
        $servicio->actualizarRol(User::ROL_TECNICO, [], $directos);
        $servicio->actualizarUsuario($usuario->id, $directos, []);

        Livewire::test(Individuales::class)->call('alternar', $directos[0])
            ->assertSet('confirmacion', 'dependencias')->call('confirmar')
            ->assertSet('cambios', array_fill_keys($directos, false))
            ->call('revisar')->call('confirmar')->assertHasNoErrors();

        $this->assertSame([], $servicio->consultarUsuario($usuario->id)['directos']);
        $this->assertTrue($usuario->fresh()->can(self::VER));
    }

    public function test_revocar_la_delegacion_antes_de_confirmar_impide_el_guardado(): void
    {
        $admin = $this->cuenta(User::ROL_ADMINISTRADOR)->givePermissionTo(CatalogoPermisos::DELEGACION);
        $tecnico = $this->cuenta(User::ROL_TECNICO);
        $this->actingAs($this->superadmin);
        app(AdministrarPermisos::class)->actualizarRol(User::ROL_TECNICO, [], [self::EXPORTAR]);

        $editor = Livewire::actingAs($admin)->test(Individuales::class)
            ->call('alternar', self::EXPORTAR)->call('revisar');
        $admin->fresh()->revokePermissionTo(CatalogoPermisos::DELEGACION);
        $editor->call('confirmar')->assertForbidden();
        $this->assertFalse($tecnico->fresh()->can(self::EXPORTAR));
    }

    public function test_tecnicos_y_cuentas_inactivas_no_pueden_abrir_los_componentes(): void
    {
        $tecnico = $this->cuenta(User::ROL_TECNICO);
        $inactivo = User::factory()->create(['activo' => false])->assignRole(User::ROL_SUPERADMINISTRADOR);
        foreach ([$tecnico, $inactivo] as $actor) {
            Livewire::actingAs($actor)->test(Roles::class)->assertForbidden();
            Livewire::actingAs($actor)->test(Individuales::class)->assertForbidden();
        }
    }

    public function test_no_se_puede_confirmar_un_cambio_sin_revisar_o_con_accesos_desactualizados(): void
    {
        Livewire::actingAs($this->superadmin)->test(Roles::class)->call('confirmar')->assertForbidden();
        $editor = Livewire::actingAs($this->superadmin)->test(Roles::class)
            ->call('alternar', self::EXPORTAR)->call('revisar');
        $servicio = app(AdministrarPermisos::class);
        $servicio->actualizarRol(User::ROL_ADMINISTRADOR, [], ['auditoria.exportar']);
        $editor->call('confirmar')->assertHasErrors('permisos')->assertDontSee('Los accesos cambiaron')
            ->assertDispatched('toast', type: 'warning', message: 'Los accesos cambiaron. Revisa la selección antes de confirmar de nuevo.')
            ->assertSet('cambios', [self::EXPORTAR => false])
            ->assertNotDispatched('toast', type: 'success');
        $this->assertContains(self::EXPORTAR, $servicio->consultarRol(User::ROL_ADMINISTRADOR)['habilitados']);
    }

    public function test_agregar_y_restablecer_solo_modifican_los_permisos_directos_del_usuario_seleccionado(): void
    {
        $primero = $this->cuenta(User::ROL_TECNICO);
        $segundo = $this->cuenta(User::ROL_TECNICO);
        $this->actingAs($this->superadmin);
        app(AdministrarPermisos::class)->actualizarRol(User::ROL_TECNICO, [], [self::EXPORTAR]);

        $editor = Livewire::test(Individuales::class)
            ->call('seleccionarUsuario', $primero->id)->set('filtro', 'libres')
            ->assertSee('Exportar listado')->assertDontSee('Heredado del rol')
            ->call('alternar', self::EXPORTAR)->call('revisar')->assertSee($primero->email);
        $this->assertFalse($primero->fresh()->can(self::EXPORTAR));
        $editor->call('confirmar')->assertHasNoErrors()
            ->assertDispatched('toast', type: 'success', message: 'Se actualizaron los permisos individuales del usuario.')
            ->set('filtro', 'individuales')
            ->assertSee('Permiso individual')->set('adicionales', 'con')->assertDontSee($segundo->email)
            ->call('revisarRestablecimiento')->assertSet('confirmacion', 'restablecer')
            ->assertSeeHtml('aria-labelledby="permisos-title"');
        $this->assertTrue($primero->fresh()->can(self::EXPORTAR));
        $this->assertFalse($segundo->fresh()->can(self::EXPORTAR));
        $editor->call('confirmar')->assertHasNoErrors()->assertSee('No se encontraron usuarios.')
            ->assertDispatched('toast', type: 'success', message: 'Se restablecieron los permisos individuales. La cuenta conserva los permisos de su rol.');
        $this->assertFalse($primero->fresh()->can(self::EXPORTAR));
        $this->assertTrue($primero->fresh()->can(self::VER));
    }

    public function test_delegacion_limita_navegacion_listado_y_seleccion_a_tecnicos(): void
    {
        $admin = $this->cuenta(User::ROL_ADMINISTRADOR)->givePermissionTo(CatalogoPermisos::DELEGACION);
        $otro = $this->cuenta(User::ROL_ADMINISTRADOR);
        $tecnico = $this->cuenta(User::ROL_TECNICO);
        $this->entrar($admin);
        $this->get(route('administracion.configuracion'))->assertOk()->assertDontSee('Roles y permisos')->assertSee('Permisos individuales');
        Livewire::actingAs($admin)->test(Individuales::class)
            ->assertSee($tecnico->email)->assertDontSee($otro->email)->assertDontSee($this->superadmin->email)
            ->set('estadoUsuario', 'inactivo')->assertSee('No se encontraron usuarios.')
            ->call('limpiarUsuarios')->set('buscarUsuario', $tecnico->email)->assertSet('usuarioId', $tecnico->id)
            ->call('seleccionarUsuario', $otro->id)->assertForbidden();
    }
}
