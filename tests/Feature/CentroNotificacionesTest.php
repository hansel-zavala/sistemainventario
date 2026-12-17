<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\CentroNotificaciones;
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
}
