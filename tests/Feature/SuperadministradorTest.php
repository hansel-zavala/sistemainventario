<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Administracion\Usuarios\Index;
use App\Models\Auditoria;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SuperadministradorTest extends TestCase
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

    public function test_role_seeding_is_idempotent_and_does_not_promote_anyone(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create()->assignRole(User::ROL_ADMINISTRADOR);

        $this->seed(RoleSeeder::class);

        $this->assertCount(3, Role::where('guard_name', 'web')->get());
        $this->assertSame([User::ROL_ADMINISTRADOR], $admin->fresh()->getRoleNames()->all());
        $this->assertFalse(User::role(User::ROL_SUPERADMINISTRADOR)->exists());
    }

    public function test_initial_assignment_requires_confirmation_and_an_active_existing_account(): void
    {
        $adminRole = Role::create(['name' => User::ROL_ADMINISTRADOR, 'guard_name' => 'web']);
        $admin = User::factory()->create(['activo' => true])->assignRole($adminRole);
        $permiso = Permission::create(['name' => 'inventario.equipos.exportar', 'guard_name' => 'web']);
        $admin->givePermissionTo($permiso);
        $inactive = User::factory()->create(['activo' => false]);
        $other = User::factory()->create(['activo' => true]);

        $this->artisan('usuarios:inicializar-superadmin', ['usuario' => $admin->id])->assertFailed();
        $this->artisan('usuarios:inicializar-superadmin', ['usuario' => $inactive->id, '--confirmar' => true])->assertFailed();
        $this->assertDatabaseMissing('roles', ['name' => User::ROL_SUPERADMINISTRADOR]);

        $this->artisan('usuarios:inicializar-superadmin', ['usuario' => $admin->id, '--confirmar' => true])->assertSuccessful();
        $this->artisan('usuarios:inicializar-superadmin', ['usuario' => $admin->id, '--confirmar' => true])->assertSuccessful();
        $this->artisan('usuarios:inicializar-superadmin', ['usuario' => $other->id, '--confirmar' => true])->assertFailed();

        $this->assertSame([User::ROL_SUPERADMINISTRADOR], $admin->fresh()->getRoleNames()->all());
        $this->assertTrue($admin->fresh()->hasDirectPermission($permiso));
        $this->assertFalse($other->fresh()->hasRole(User::ROL_SUPERADMINISTRADOR));
        $this->assertSame(1, Auditoria::query()->where('registro_id', $admin->id)->where('accion', 'cambio_rol')->count());
    }

    public function test_active_superadmin_can_access_administration_and_new_permissions(): void
    {
        $this->seed(PermissionSeeder::class);
        $superadmin = User::factory()->create(['activo' => true])->assignRole(User::ROL_SUPERADMINISTRADOR);
        $inactive = User::factory()->create(['activo' => false])->assignRole(User::ROL_SUPERADMINISTRADOR);
        Gate::define('control-de-negocio', fn (User $user): bool => false);

        $this->post(route('login.store'), ['email' => $superadmin->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->get(route('administracion.usuarios'))->assertOk()->assertSee('Superadministrador');
        $this->get(route('administracion.auditorias'))->assertOk();
        $this->get(route('administracion.configuracion'))->assertOk();
        $this->get(route('taller.atencion.index'))->assertOk();

        $this->assertFalse($superadmin->can('inventario.prueba.exportar'));
        Permission::create(['name' => 'inventario.prueba.exportar', 'guard_name' => 'web']);
        $this->assertTrue($superadmin->can('inventario.prueba.exportar'));
        $this->assertFalse($superadmin->can('control-de-negocio'));
        $this->assertFalse($inactive->can('inventario.prueba.exportar'));
        $this->assertFalse($inactive->can('acceder-taller'));
    }

    public function test_user_notifications_distinguish_validation_creation_and_unchanged_accounts(): void
    {
        $this->seed(PermissionSeeder::class);
        $admin = User::factory()->create(['activo' => true])->assignRole(User::ROL_SUPERADMINISTRADOR);
        $password = fake()->password(12, 18);
        $form = Livewire::actingAs($admin)->test(Index::class)->call('crearUsuario')
            ->assertSeeHtml('x-on:submit.prevent="reviewUser()"')
            ->call('guardarUsuario')->assertHasErrors(['email', 'name', 'password'])
            ->assertDispatched('toast', type: 'warning', message: 'Corrige los campos señalados antes de guardar.')
            ->set('name', 'Usuario de prueba')->set('email', strtoupper($admin->email))
            ->set('password', $password)->set('password_confirmation', $password)
            ->call('guardarUsuario')->assertHasErrors('email')->assertSet('mostrarModal', true)
            ->assertDispatched('toast', type: 'warning', message: 'Este correo electrónico ya se encuentra registrado.')
            ->set('email', 'tecnico@example.test')->call('guardarUsuario')->assertHasNoErrors()
            ->assertDispatched('toast', type: 'success', message: 'Usuario creado correctamente.')
            ->assertSet('mostrarModal', false)->assertSet('password', '');

        $usuario = User::where('email', 'tecnico@example.test')->sole();
        $form->call('editarUsuario', $usuario->id)->call('guardarUsuario')
            ->assertDispatched('toast', type: 'info', message: 'La cuenta sigue sin cambios.')
            ->call('editarUsuario', $usuario->id)->set('name', 'Nombre actualizado')->call('guardarUsuario')
            ->assertDispatched('toast', type: 'success', message: 'Usuario actualizado correctamente.');
        $this->assertSame('Nombre actualizado', $usuario->refresh()->name);
        $this->assertSame(2, $admin->unreadNotifications()->count());
        $this->assertSame(0, $usuario->notifications()->count());
    }

    public function test_administrator_cannot_promote_or_open_a_superadmin_account(): void
    {
        $this->seed(PermissionSeeder::class);
        $admin = User::factory()->create(['activo' => true])->assignRole(User::ROL_ADMINISTRADOR);
        $superadmin = User::factory()->create(['activo' => true])->assignRole(User::ROL_SUPERADMINISTRADOR);
        $tech = User::factory()->create(['activo' => true])->assignRole(User::ROL_TECNICO);

        Livewire::actingAs($admin)->test(Index::class)->assertDontSee($superadmin->email)
            ->call('editarUsuario', $superadmin->id)->assertForbidden();

        Livewire::actingAs($admin)->test(Index::class)->call('editarUsuario', $tech->id)
            ->set('rolUsuario', User::ROL_SUPERADMINISTRADOR)->call('guardarUsuario')->assertHasErrors('rolUsuario');

        $this->assertSame([User::ROL_TECNICO], $tech->fresh()->getRoleNames()->all());
        $this->assertTrue($superadmin->fresh()->esSuperadministradorActivo());
    }

    public function test_administrator_cannot_save_a_form_opened_before_the_target_was_promoted(): void
    {
        $this->seed(PermissionSeeder::class);
        $admin = User::factory()->create(['activo' => true])->assignRole(User::ROL_ADMINISTRADOR);
        $tech = User::factory()->create(['activo' => true])->assignRole(User::ROL_TECNICO);

        $form = Livewire::actingAs($admin)->test(Index::class)->call('editarUsuario', $tech->id);
        $tech->syncRoles([User::ROL_SUPERADMINISTRADOR]);

        $form->set('activoUsuario', false)->call('guardarUsuario')->assertForbidden();
        $this->assertTrue($tech->fresh()->esSuperadministradorActivo());
    }

    public function test_superadmin_can_promote_another_account_and_cannot_demote_the_last_active_one(): void
    {
        $this->seed(PermissionSeeder::class);
        $superadmin = User::factory()->create(['activo' => true])->assignRole(User::ROL_SUPERADMINISTRADOR);
        $candidate = User::factory()->create(['activo' => true])->assignRole(User::ROL_TECNICO);
        $permiso = Permission::findByName('inventario.equipos.exportar', 'web');
        $candidate->givePermissionTo($permiso);

        Livewire::actingAs($superadmin)->test(Index::class)->call('editarUsuario', $superadmin->id)
            ->set('rolUsuario', User::ROL_ADMINISTRADOR)->call('guardarUsuario')->assertHasErrors('rolUsuario');

        Livewire::actingAs($superadmin)->test(Index::class)->call('editarUsuario', $candidate->id)
            ->set('rolUsuario', User::ROL_SUPERADMINISTRADOR)->call('guardarUsuario')->assertHasNoErrors()
            ->assertDispatched('toast', type: 'success', message: 'Se actualizó la cuenta con el rol Superadministrador.');
        $this->assertSame([User::ROL_SUPERADMINISTRADOR], $candidate->fresh()->getRoleNames()->all());
        $this->assertTrue($candidate->fresh()->hasDirectPermission($permiso));

        Livewire::actingAs($candidate->fresh())->test(Index::class)->call('editarUsuario', $superadmin->id)
            ->set('activoUsuario', false)->call('guardarUsuario')->assertHasNoErrors()
            ->assertDispatched('toast', type: 'success', message: 'Usuario desactivado correctamente.');
        $this->assertFalse($superadmin->fresh()->activo);

        Livewire::actingAs($candidate->fresh())->test(Index::class)->call('editarUsuario', $candidate->id)
            ->set('activoUsuario', false)->call('guardarUsuario')->assertHasErrors('activoUsuario')
            ->assertDispatched('toast', type: 'warning', message: 'No puede desactivar su propio usuario.');
        $this->assertTrue($candidate->fresh()->esSuperadministradorActivo());

        Livewire::actingAs($candidate->fresh())->test(Index::class)->call('editarUsuario', $superadmin->id)
            ->set('activoUsuario', true)->call('guardarUsuario')->assertHasNoErrors()
            ->assertDispatched('toast', type: 'success', message: 'Usuario activado correctamente.');
    }

    public function test_cannot_delete_the_last_active_superadmin(): void
    {
        $this->seed(RoleSeeder::class);
        $superadmin = User::factory()->create(['activo' => true])->assignRole(User::ROL_SUPERADMINISTRADOR);
        User::factory()->create(['activo' => false])->assignRole(User::ROL_SUPERADMINISTRADOR);

        try {
            $superadmin->delete();
            $this->fail('The last active superadmin was deleted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('usuario', $exception->errors());
        }

        $this->assertTrue($superadmin->fresh()->esSuperadministradorActivo());
    }

    public function test_migration_keeps_the_highest_existing_role_and_direct_permissions(): void
    {
        $migration = require database_path('migrations/2026_12_14_110331_enforce_single_role_on_model_has_roles_table.php');
        $migration->down();
        $this->seed(RoleSeeder::class);
        $superadmin = User::factory()->create(['activo' => true])
            ->assignRole([User::ROL_ADMINISTRADOR, User::ROL_SUPERADMINISTRADOR]);
        $inactive = User::factory()->create(['activo' => false])
            ->assignRole([User::ROL_TECNICO, User::ROL_ADMINISTRADOR]);
        $tech = User::factory()->create(['activo' => true])->assignRole(User::ROL_TECNICO);
        $permiso = Permission::create(['name' => 'inventario.equipos.exportar', 'guard_name' => 'web']);
        $superadmin->givePermissionTo($permiso);

        $migration->up();

        $this->assertSame([User::ROL_SUPERADMINISTRADOR], $superadmin->fresh()->getRoleNames()->all());
        $this->assertTrue($superadmin->fresh()->esSuperadministradorActivo());
        $this->assertTrue($superadmin->fresh()->hasDirectPermission($permiso));
        $this->assertSame([User::ROL_ADMINISTRADOR], $inactive->fresh()->getRoleNames()->all());
        $this->assertFalse($inactive->fresh()->activo);
        $this->assertSame([User::ROL_TECNICO], $tech->fresh()->getRoleNames()->all());
        $this->assertSame(2, Auditoria::where('accion', 'cambio_rol')->count());
    }

    public function test_the_database_rejects_an_additional_role_without_losing_the_original(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create()->assignRole(User::ROL_ADMINISTRADOR);

        try {
            $admin->assignRole(User::ROL_TECNICO);
            $this->fail('A second role was accepted.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame([User::ROL_ADMINISTRADOR], $admin->fresh()->getRoleNames()->all());
        }
    }

    public function test_admin_seeder_respects_the_role_assigned_after_initialization(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $admin = User::sole();
        $this->assertSame([User::ROL_ADMINISTRADOR], $admin->getRoleNames()->all());
        $admin->syncRoles([User::ROL_SUPERADMINISTRADOR]);

        $this->seed(AdminUserSeeder::class);

        $this->assertSame([User::ROL_SUPERADMINISTRADOR], $admin->fresh()->getRoleNames()->all());
    }
}
