<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Administracion\Auditorias\Index;
use App\Livewire\Administracion\Usuarios\Index as Usuarios;
use App\Models\Auditoria;
use App\Models\User;
use App\Services\Administracion\Auditorias\AuditoriasTable;
use App\Services\Administracion\Permisos\AdministrarPermisos;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuditoriaPermisosTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const EXPORTAR = 'inventario.equipos.exportar';

    private const PANEL = 'dashboard.ver';

    /** @return array<string, mixed> */
    protected function migrateFreshUsing(): array
    {
        return ['--realpath' => true, '--path' => array_values(array_filter(
            glob(database_path('migrations/*.php')),
            fn (string $path): bool => ! str_contains($path, '082647_upgrade_prestamos'),
        ))];
    }

    public function test_rol_registra_diferencias_reales_y_el_detalle_se_puede_filtrar(): void
    {
        $actor = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create();
        $this->actingAs($actor);
        $servicio = app(AdministrarPermisos::class);
        $servicio->actualizarRol(User::ROL_TECNICO, [self::PANEL], [self::EXPORTAR]);
        $servicio->actualizarRol(User::ROL_TECNICO, [], [self::EXPORTAR]);

        $evento = Auditoria::sole();
        $this->assertSame($actor->id, $evento->usuario_id);
        $this->assertSame(Role::class, $evento->modelo);
        $this->assertSame(Role::findByName(User::ROL_TECNICO)->id, $evento->registro_id);
        $this->assertSame('permisos_rol', $evento->accion);
        $this->assertSame('exitoso', $evento->valores_nuevos['resultado']);
        $this->assertContains(self::EXPORTAR, $evento->valores_anteriores['permisos']);
        $this->assertNotContains(self::EXPORTAR, $evento->valores_nuevos['permisos']);
        $this->assertSame([self::EXPORTAR], $evento->valores_nuevos['retirados']);
        $this->assertSame([], $evento->valores_nuevos['agregados']);

        Livewire::test(Index::class)->set('filtroModulo', Role::class)->set('filtroAccion', 'permisos_rol')
            ->set('buscar', 'Técnico')->assertSee('Técnico (#'.$evento->registro_id.')')
            ->assertDontSee('Equipos tecnológicos · Exportar listado')
            ->call('verDetalle', $evento->id)->assertSee('Permisos retirados (1)')
            ->assertSee('Equipos tecnológicos · Exportar listado')->assertSee('Resultado exitoso');
    }

    public function test_los_cambios_individuales_excluyen_heredados_y_conservan_el_nombre_historico(): void
    {
        $actor = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create();
        $usuario = User::factory()->conRol()->create(['name' => 'Cuenta original']);
        $this->actingAs($actor);
        $servicio = app(AdministrarPermisos::class);
        $servicio->actualizarRol(User::ROL_TECNICO, [], [self::PANEL, self::EXPORTAR]);
        $servicio->actualizarUsuario($usuario->id, [self::PANEL], []);
        $servicio->actualizarUsuario($usuario->id, [self::EXPORTAR], [self::PANEL]);
        $servicio->actualizarUsuario($usuario->id, [], [self::EXPORTAR]);
        $servicio->actualizarUsuario($usuario->id, [self::PANEL], []);
        $servicio->restablecerUsuario($usuario->id);
        $servicio->restablecerUsuario($usuario->id);
        $usuario->update(['name' => 'Cuenta renombrada']);

        $eventos = Auditoria::where('modelo', User::class)->where('registro_id', $usuario->id)->orderBy('id')->get();
        $this->assertSame(['asignacion_individual', 'cambio_permisos_individuales', 'retiro_individual', 'asignacion_individual', 'restablecimiento_individual'], $eventos->pluck('accion')->all());
        $this->assertSame([self::PANEL], $eventos[1]->valores_anteriores['permisos']);
        $this->assertSame([self::EXPORTAR], $eventos[1]->valores_nuevos['agregados']);
        $this->assertSame([self::PANEL], $eventos[1]->valores_nuevos['retirados']);
        $this->assertSame([self::PANEL], $eventos[4]->valores_nuevos['retirados']);
        $this->assertSame([], $eventos[4]->valores_nuevos['permisos']);
        $this->assertTrue($usuario->fresh()->can('inventario.equipos.ver'));
        $resumen = app(AuditoriasTable::class)->query(['buscar' => 'Cuenta original', 'filtroAccion' => 'restablecimiento_individual'])->sole();
        $this->assertSame(['Cuenta original (#'.$usuario->id.')', 'Restablecimiento de permisos individuales'], AuditoriasTable::row($resumen, ['registro', 'accion']));
        $this->assertArrayNotHasKey('valores_nuevos', $resumen->getAttributes());
    }

    public function test_cambiar_de_rol_registra_la_herencia_sin_duplicar_el_evento(): void
    {
        $actor = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create();
        $usuario = User::factory()->conRol()->create();
        Livewire::actingAs($actor)->test(Usuarios::class)->call('editarUsuario', $usuario->id)
            ->set('rolUsuario', User::ROL_ADMINISTRADOR)->call('guardarUsuario')->assertHasNoErrors();
        $evento = Auditoria::where('accion', 'cambio_rol')->sole();
        $this->assertSame(User::ROL_TECNICO, $evento->valores_anteriores['rol']);
        $this->assertSame(User::ROL_ADMINISTRADOR, $evento->valores_nuevos['rol']);
        $this->assertContains('usuarios.ver', $evento->valores_nuevos['agregados']);
        $this->assertSame([], $evento->valores_nuevos['retirados']);
    }

    public function test_las_operaciones_rechazadas_no_generan_cambios_exitosos(): void
    {
        $actor = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create();
        $this->actingAs($actor);
        $servicio = app(AdministrarPermisos::class);
        try {
            $servicio->actualizarRol(User::ROL_TECNICO, [], ['inventario.equipos.ver']);
            $this->fail('Se retiró una dependencia necesaria.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('permisos', $error->errors());
        }
        try {
            $servicio->actualizarRol(User::ROL_SUPERADMINISTRADOR, [], [self::PANEL]);
            $this->fail('Se modificó un rol protegido.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('auditorias', 0);
        }
    }

    public function test_un_fallo_al_auditar_revierte_la_modificacion(): void
    {
        $actor = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create();
        $this->actingAs($actor);
        Auditoria::creating(static function (Auditoria $evento): void {
            throw new RuntimeException('Auditoría no disponible');
        });

        try {
            app(AdministrarPermisos::class)->actualizarRol(User::ROL_TECNICO, [], [self::PANEL]);
            $this->fail('Se guardó sin registrar la auditoría.');
        } catch (RuntimeException $error) {
            $this->assertSame('Auditoría no disponible', $error->getMessage());
        }

        $this->assertTrue(Role::findByName(User::ROL_TECNICO)->hasPermissionTo(self::PANEL));
        $this->assertDatabaseCount('auditorias', 0);
    }
}
