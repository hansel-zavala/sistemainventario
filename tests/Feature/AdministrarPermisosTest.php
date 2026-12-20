<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Administracion\Permisos\AdministrarPermisos;
use App\Services\Administracion\Permisos\CatalogoPermisos;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdministrarPermisosTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const EXPORTAR = 'inventario.equipos.exportar';

    private const CONSULTAR = 'inventario.equipos.ver';

    /** @return array<string, mixed> */
    protected function migrateFreshUsing(): array
    {
        return ['--realpath' => true, '--path' => array_values(array_filter(
            glob(database_path('migrations/*.php')),
            fn (string $path): bool => ! str_contains($path, '082647_upgrade_prestamos'),
        ))];
    }

    private function preparar(): AdministrarPermisos
    {
        $this->seed(PermissionSeeder::class);
        $this->actingAs($this->cuenta(User::ROL_SUPERADMINISTRADOR));

        return app(AdministrarPermisos::class);
    }

    private function cuenta(string $rol): User
    {
        return User::factory()->create(['activo' => true])->assignRole($rol);
    }

    public function test_catalogo_inicial_conserva_personalizaciones_incluso_si_se_vacia_un_rol(): void
    {
        $servicio = $this->preparar();
        $this->assertDatabaseCount('permissions', 137);
        $this->assertCount(120, $servicio->consultarRol(User::ROL_TECNICO)['habilitados']);
        $this->assertCount(133, $servicio->consultarRol(User::ROL_ADMINISTRADOR)['habilitados']);
        $this->assertCount(137, $servicio->consultarRol(User::ROL_SUPERADMINISTRADOR)['habilitados']);
        $this->assertSame([], $servicio->consultarRol(User::ROL_SUPERADMINISTRADOR)['editables']);

        $tecnico = $this->cuenta(User::ROL_TECNICO);
        $servicio->actualizarRol(User::ROL_TECNICO, [], CatalogoPermisos::asignables(User::ROL_TECNICO));
        $servicio->actualizarUsuario($tecnico->id, [self::CONSULTAR], []);
        $servicio->actualizarRol(User::ROL_ADMINISTRADOR, [], ['auditoria.exportar']);
        $this->seed(PermissionSeeder::class);

        $this->assertDatabaseCount('permissions', 137);
        $this->assertSame([], $servicio->consultarRol(User::ROL_TECNICO)['habilitados']);
        $this->assertSame([self::CONSULTAR], $servicio->consultarUsuario($tecnico->id)['directos']);
        $this->assertNotContains('auditoria.exportar', $servicio->consultarRol(User::ROL_ADMINISTRADOR)['habilitados']);
    }

    public function test_permiso_individual_solo_afecta_al_tecnico_seleccionado_y_el_restablecimiento_conserva_la_herencia(): void
    {
        $servicio = $this->preparar();
        $primero = $this->cuenta(User::ROL_TECNICO);
        $segundo = $this->cuenta(User::ROL_TECNICO);
        $this->assertTrue($primero->can(self::EXPORTAR));

        $servicio->actualizarRol(User::ROL_TECNICO, [], [self::EXPORTAR]);
        $this->assertFalse($primero->fresh()->can(self::EXPORTAR));
        $servicio->actualizarUsuario($primero->id, [self::EXPORTAR], []);

        $estado = $servicio->consultarUsuario($primero->id);
        $this->assertSame([self::EXPORTAR], $estado['directos']);
        $this->assertContains(self::CONSULTAR, $estado['heredados']);
        $this->assertCount(120, $estado['efectivos']);
        $this->assertTrue($primero->fresh()->can(self::EXPORTAR));
        $this->assertFalse($segundo->fresh()->can(self::EXPORTAR));

        $servicio->actualizarRol(User::ROL_TECNICO, [self::EXPORTAR], []);
        $estado = $servicio->consultarUsuario($primero->id);
        $this->assertSame([self::EXPORTAR], $estado['directos']);
        $this->assertNotContains(self::EXPORTAR, $estado['editables']);
        $this->assertCount(120, $estado['efectivos']);

        $servicio->restablecerUsuario($primero->id);
        $this->assertSame([], $servicio->consultarUsuario($primero->id)['directos']);
        $this->assertTrue($primero->fresh()->can(self::EXPORTAR));
        $this->assertTrue($segundo->fresh()->can(self::EXPORTAR));
    }

    public function test_solo_el_superadministrador_puede_editar_roles_aun_con_asignaciones_incompatibles(): void
    {
        $servicio = $this->preparar();
        $admin = $this->cuenta(User::ROL_ADMINISTRADOR)->givePermissionTo('roles.gestionar');
        $this->actingAs($admin);
        $exclusivo = Permission::findByName('roles.gestionar', 'web');
        $this->assertFalse($admin->can('roles.gestionar'));
        $this->assertFalse($admin->hasPermissionTo($exclusivo));
        $this->assertFalse($admin->checkPermissionTo($exclusivo->id));

        $this->expectException(AuthorizationException::class);
        $servicio->actualizarRol(User::ROL_TECNICO, [], [self::EXPORTAR]);
    }

    public function test_rechaza_una_edicion_si_el_responsable_fue_desactivado_despues_de_consultar(): void
    {
        $servicio = $this->preparar();
        $this->cuenta(User::ROL_SUPERADMINISTRADOR);
        $servicio->consultarRol(User::ROL_TECNICO);
        User::query()->findOrFail(auth()->id())->update(['activo' => false]);

        $this->expectException(AuthorizationException::class);
        $servicio->actualizarRol(User::ROL_TECNICO, [], [self::EXPORTAR]);
    }

    public function test_rechaza_cambios_en_un_rol_si_se_retira_un_requisito_sin_sus_acciones(): void
    {
        $servicio = $this->preparar();
        try {
            $servicio->actualizarRol(User::ROL_TECNICO, [], [self::CONSULTAR, 'dashboard.ver']);
            $this->fail('Se guardó una configuración incompleta.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString(self::CONSULTAR, $error->errors()['permisos'][0]);
        }

        $this->assertCount(120, $servicio->consultarRol(User::ROL_TECNICO)['habilitados']);
    }

    #[TestWith([['dashboard.ver'], ['dashboard.ver']])]
    #[TestWith([[true], []])]
    #[TestWith([[], ['dashboard.ver', 'dashboard.ver']])]
    public function test_rechaza_listas_invalidas_o_contradictorias(array $agregar, array $retirar): void
    {
        $servicio = $this->preparar();
        $this->expectException(ValidationException::class);
        $servicio->actualizarRol(User::ROL_TECNICO, $agregar, $retirar);
    }

    public function test_un_administrador_necesita_delegacion_directa_y_no_puede_otorgar_permisos_ajenos(): void
    {
        $servicio = $this->preparar();
        $admin = $this->cuenta(User::ROL_ADMINISTRADOR);
        $tecnico = $this->cuenta(User::ROL_TECNICO);
        $servicio->actualizarRol(User::ROL_TECNICO, [], [self::EXPORTAR]);
        $servicio->actualizarRol(User::ROL_ADMINISTRADOR, [], [self::EXPORTAR]);
        Role::findByName(User::ROL_ADMINISTRADOR, 'web')->givePermissionTo(CatalogoPermisos::DELEGACION);
        $this->assertFalse($admin->fresh()->can(CatalogoPermisos::DELEGACION));
        $admin->givePermissionTo(CatalogoPermisos::DELEGACION);
        $this->actingAs($admin);

        $this->expectException(AuthorizationException::class);
        $servicio->actualizarUsuario($tecnico->id, [self::EXPORTAR], []);
    }

    #[TestWith([User::ROL_SUPERADMINISTRADOR, 'dashboard.ver'])]
    #[TestWith([User::ROL_ADMINISTRADOR, 'usuarios.gestionar-roles'])]
    #[TestWith([User::ROL_ADMINISTRADOR, CatalogoPermisos::DELEGACION])]
    #[TestWith([User::ROL_TECNICO, 'auditoria.ver'])]
    #[TestWith([User::ROL_TECNICO, 'no.existe'])]
    public function test_rechaza_permisos_protegidos_o_desconocidos_en_roles(string $rol, string $permiso): void
    {
        $servicio = $this->preparar();
        $this->expectException(AuthorizationException::class);
        $servicio->actualizarRol($rol, [$permiso], []);
    }

    #[TestWith([User::ROL_ADMINISTRADOR, 'roles.gestionar'])]
    #[TestWith([User::ROL_TECNICO, 'usuarios.ver'])]
    #[TestWith([User::ROL_TECNICO, CatalogoPermisos::DELEGACION])]
    #[TestWith([User::ROL_SUPERADMINISTRADOR, 'dashboard.ver'])]
    public function test_protege_los_permisos_individuales_segun_el_rol_destino(string $rol, string $permiso): void
    {
        $servicio = $this->preparar();
        $destino = $this->cuenta($rol);
        $this->expectException(AuthorizationException::class);
        $servicio->actualizarUsuario($destino->id, [$permiso], []);
    }

    public function test_no_se_puede_retirar_un_permiso_heredado_individualmente(): void
    {
        $servicio = $this->preparar();
        $tecnico = $this->cuenta(User::ROL_TECNICO);
        $this->expectException(AuthorizationException::class);
        $servicio->actualizarUsuario($tecnico->id, [], [self::CONSULTAR]);
    }

    public function test_delegacion_directa_permite_agregar_y_retirar_hasta_que_se_revoca(): void
    {
        $servicio = $this->preparar();
        $superadmin = auth()->user();
        $admin = $this->cuenta(User::ROL_ADMINISTRADOR);
        $tecnico = $this->cuenta(User::ROL_TECNICO);
        $servicio->actualizarRol(User::ROL_TECNICO, [], [self::EXPORTAR]);
        $servicio->actualizarUsuario($admin->id, [CatalogoPermisos::DELEGACION], []);
        $this->actingAs($admin);
        $servicio->actualizarUsuario($tecnico->id, [self::EXPORTAR], []);
        $this->assertTrue($tecnico->fresh()->can(self::EXPORTAR));
        $servicio->actualizarUsuario($tecnico->id, [], [self::EXPORTAR]);
        $this->assertFalse($tecnico->fresh()->can(self::EXPORTAR));

        $this->actingAs($superadmin);
        $servicio->restablecerUsuario($admin->id);
        $this->actingAs($admin);
        $this->expectException(AuthorizationException::class);
        $servicio->actualizarUsuario($tecnico->id, [self::EXPORTAR], []);
    }

    #[TestWith(['propia'])]
    #[TestWith(['otro'])]
    #[TestWith(['superadmin'])]
    public function test_administrador_delegado_solo_gestiona_tecnicos(string $destino): void
    {
        $servicio = $this->preparar();
        $admin = $this->cuenta(User::ROL_ADMINISTRADOR);
        $id = match ($destino) {
            'propia' => $admin->id,
            'otro' => $this->cuenta(User::ROL_ADMINISTRADOR)->id,
            'superadmin' => auth()->id(),
        };
        $servicio->actualizarUsuario($admin->id, [CatalogoPermisos::DELEGACION], []);
        $this->actingAs($admin);
        $this->expectException(AuthorizationException::class);
        $servicio->restablecerUsuario($id);
    }

    public function test_restablecimiento_delegado_es_atomico_si_un_permiso_queda_fuera_del_alcance(): void
    {
        $servicio = $this->preparar();
        $admin = $this->cuenta(User::ROL_ADMINISTRADOR);
        $tecnico = $this->cuenta(User::ROL_TECNICO);
        $directos = [self::EXPORTAR, 'dashboard.ver'];
        $servicio->actualizarRol(User::ROL_TECNICO, [], $directos);
        $servicio->actualizarRol(User::ROL_ADMINISTRADOR, [], [self::EXPORTAR]);
        $servicio->actualizarUsuario($tecnico->id, $directos, []);
        $servicio->actualizarUsuario($admin->id, [CatalogoPermisos::DELEGACION], []);
        $this->actingAs($admin);

        $estado = $servicio->consultarUsuario($tecnico->id);
        $this->assertFalse($estado['puedeRestablecer']);
        $this->assertNotContains(self::EXPORTAR, $estado['editables']);
        try {
            $servicio->restablecerUsuario($tecnico->id);
            $this->fail('El restablecimiento excedió el alcance del administrador.');
        } catch (AuthorizationException) {
            $this->assertEqualsCanonicalizing($directos, $tecnico->fresh()->getPermissionNames()->all());
        }
    }

    #[TestWith(['inventario.equipos.ver', 'inventario.equipos.editar'])]
    #[TestWith(['inventario.equipos.detalle', 'inventario.equipos.historial'])]
    #[TestWith(['inventario.equipos.crear', 'taller.ingresos.dar-alta-equipo'])]
    public function test_valida_dependencias_de_permisos_directos(string $requisito, string $accion): void
    {
        $servicio = $this->preparar();
        $tecnico = $this->cuenta(User::ROL_TECNICO);
        $servicio->actualizarRol(User::ROL_TECNICO, [], CatalogoPermisos::asignables(User::ROL_TECNICO));
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage($requisito);
        $servicio->actualizarUsuario($tecnico->id, [$accion], []);
    }

    public function test_retirar_una_dependencia_del_rol_suspende_el_acceso_sin_borrar_el_permiso_directo(): void
    {
        $servicio = $this->preparar();
        $tecnico = $this->cuenta(User::ROL_TECNICO);
        $servicio->actualizarRol(User::ROL_TECNICO, [], [self::EXPORTAR]);
        $servicio->actualizarUsuario($tecnico->id, [self::EXPORTAR], []);
        $servicio->actualizarRol(User::ROL_TECNICO, [], CatalogoPermisos::asignables(User::ROL_TECNICO));

        $this->assertFalse($tecnico->fresh()->can(self::EXPORTAR));
        $this->assertSame([self::EXPORTAR], $servicio->consultarUsuario($tecnico->id)['directos']);
        $servicio->actualizarRol(User::ROL_TECNICO, [self::CONSULTAR], []);
        $this->assertTrue($tecnico->fresh()->can(self::EXPORTAR));
    }

    public function test_conserva_permisos_personalizados_fuera_del_catalogo(): void
    {
        $servicio = $this->preparar();
        $personalizado = Permission::create(['name' => 'externo.consultar', 'guard_name' => 'web']);
        $rol = Role::findByName(User::ROL_TECNICO, 'web');
        $rol->givePermissionTo($personalizado);

        $servicio->actualizarRol(User::ROL_TECNICO, [], [self::EXPORTAR]);
        $this->assertTrue($rol->fresh()->hasPermissionTo($personalizado));
    }
}
