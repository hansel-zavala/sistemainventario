<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\CentroNotificaciones;
use App\Models\Insumo;
use App\Models\User;
use App\Notifications\OperacionCompletada;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CentroNotificacionesTest extends TestCase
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

    public function test_abrir_no_marca_avisos_y_la_lectura_solo_afecta_a_la_cuenta_actual(): void
    {
        $usuario = User::factory()->create(['activo' => true]);
        $otra = User::factory()->create(['activo' => true]);
        $otra->notify(new OperacionCompletada('Privado', 'Información ajena'));
        $ajeno = $otra->notifications()->sole();

        $panel = Livewire::actingAs($usuario)->test(CentroNotificaciones::class)
            ->assertSee('0 sin leer')->call('abrir')->assertSee('Aún no tienes notificaciones.');
        $usuario->notify(new OperacionCompletada('Inventario', 'Equipo registrado'));
        $aviso = $usuario->notifications()->sole();
        $usuario->notify(new OperacionCompletada('Taller', 'Ingreso registrado'));
        $panel->call('abrir')->assertSee('2 sin leer')->assertSee('Equipo registrado')
            ->assertDontSee('Información ajena')->call('marcarLeida', $ajeno->id)->assertSee('2 sin leer')
            ->call('marcarLeida', $aviso->id)->assertSee('1 sin leer')->assertSee('Leída el');
        $lectura = $aviso->refresh()->read_at;
        $this->assertNotNull($lectura);
        $this->travel(2)->minutes();
        $panel->call('marcarLeida', $aviso->id)->call('marcarTodas')->assertSee('0 sin leer');
        $this->assertTrue($lectura->equalTo($aviso->refresh()->read_at));
        $this->assertNull($ajeno->refresh()->read_at);
        Livewire::test(CentroNotificaciones::class)->call('abrir')->assertSee('Equipo registrado')
            ->assertSee('Ingreso registrado')->assertSee('0 sin leer');
    }

    public function test_el_historial_se_carga_al_abrir_y_pagina_del_mas_reciente_al_mas_antiguo(): void
    {
        $usuario = User::factory()->create(['activo' => true]);
        foreach (range(1, 6) as $numero) {
            $usuario->notify(new OperacionCompletada("Aviso $numero", 'Guardado'));
            $this->travel(1)->minutes();
        }

        Livewire::actingAs($usuario)->test(CentroNotificaciones::class)
            ->assertSee('6 sin leer')->assertDontSee('Aviso 6')
            ->call('abrir')->assertSeeInOrder(['Aviso 6', 'Aviso 5'])->assertDontSee('Aviso 1')
            ->call('cambiarPagina', 2)->assertSee('Aviso 1')->assertDontSee('Aviso 6')
            ->call('marcarTodas')->assertSee('0 sin leer')->call('abrir')->assertSee('Aviso 6');
        $this->assertSame(6, $usuario->readNotifications()->count());
    }

    public function test_el_centro_requiere_una_cuenta_activa(): void
    {
        Livewire::test(CentroNotificaciones::class)->assertForbidden();
        Livewire::actingAs(User::factory()->create(['activo' => false]))
            ->test(CentroNotificaciones::class)->assertForbidden();
    }

    public function test_la_campana_detecta_alertas_nuevas_una_sola_vez_y_refleja_lecturas_externas(): void
    {
        $usuario = User::factory()->conRol()->create();
        $panel = Livewire::actingAs($usuario)->test(CentroNotificaciones::class)
            ->assertSeeHtml('wire:poll.5s.visible="actualizar"')->assertSee('0 sin leer');
        Insumo::factory()->create(['cantidad_actual' => 0]);
        $this->artisan('alertas:generar')->assertSuccessful();
        $panel->call('actualizar')->assertSee('1 sin leer')->assertDispatched('toast', type: 'warning', title: 'Sin existencias')
            ->call('actualizar')->assertNotDispatched('toast');
        Livewire::test(CentroNotificaciones::class)->call('actualizar')->assertNotDispatched('toast');
        $usuario->unreadNotifications()->update(['read_at' => now()]);
        $panel->call('actualizar')->assertSee('0 sin leer')->assertNotDispatched('toast');
    }

    public function test_las_preferencias_son_personales_y_se_pueden_reactivar_sin_duplicar(): void
    {
        $usuario = User::factory()->conRol()->create();
        $otra = User::factory()->conRol()->create();
        $insumo = Insumo::factory()->create(['cantidad_actual' => 0]);
        $panel = Livewire::actingAs($usuario)->test(CentroNotificaciones::class)
            ->call('abrir')->assertSee('1 sin leer')->call('editarPreferencias')
            ->set('preferencias.insumos', false)->set('preferencias.operaciones', false)
            ->call('actualizar')->assertSet('preferencias.insumos', false)
            ->call('guardarPreferencias')->assertHasNoErrors()->assertSee('0 sin leer')->assertDontSee($insumo->nombre);
        $this->assertFalse($usuario->refresh()->recibeNotificacion('insumos'));
        $this->assertNull($otra->refresh()->notification_preferences);
        $this->assertArrayNotHasKey('notification_preferences', $usuario->toArray());
        OperacionCompletada::registrar($usuario, 'Guardado', 'Operación de prueba.');
        $this->artisan('alertas:generar')->assertSuccessful();
        $this->assertSame(1, $usuario->notifications()->count());
        $this->assertSame(1, $otra->notifications()->count());
        $panel->call('editarPreferencias')->assertSet('preferencias.insumos', false)
            ->set('preferencias.insumos', true)->call('guardarPreferencias')->assertSee('1 sin leer');
        $this->assertSame(1, $usuario->notifications()->count());
    }

    public function test_silenciar_emergentes_mantiene_el_contador_y_cerrar_descarta_la_edicion(): void
    {
        $usuario = User::factory()->conRol()->create();
        $panel = Livewire::actingAs($usuario)->test(CentroNotificaciones::class)
            ->call('editarPreferencias')->set('preferencias.emergentes', false)->call('guardarPreferencias')
            ->call('editarPreferencias')->set('preferencias.emergentes', true)->call('cerrar')
            ->assertSet('pagina', 0)->assertSet('editando', false);
        Insumo::factory()->create(['cantidad_actual' => 0]);
        $this->artisan('alertas:generar')->assertSuccessful();
        $panel->call('actualizar')->assertSee('1 sin leer')->assertNotDispatched('toast');
    }

    public function test_no_se_aceptan_categorias_sin_permiso_ni_valores_invalidos(): void
    {
        $usuario = User::factory()->create(['activo' => true]);
        Livewire::actingAs($usuario)->test(CentroNotificaciones::class)
            ->call('editarPreferencias')->assertDontSee('Stock de insumos')
            ->set('preferencias.insumos', true)->call('guardarPreferencias')->assertHasErrors('preferencias')
            ->call('editarPreferencias')->set('preferencias.emergentes', 'invalido')
            ->call('guardarPreferencias')->assertHasErrors('preferencias.emergentes');
        $this->assertNull($usuario->refresh()->notification_preferences);
    }
}
