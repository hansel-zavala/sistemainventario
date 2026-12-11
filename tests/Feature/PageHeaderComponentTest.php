<?php

namespace Tests\Feature;

use Tests\TestCase;

class PageHeaderComponentTest extends TestCase
{
    public function test_header_renders_the_module_and_preserves_action_attributes(): void
    {
        $view = $this->blade(<<<'BLADE'
            <x-page-header title="Equipos" section="Gestión de inventario" icon="monitor" :description="$description">
                <x-slot:actions>
                    <button type="button" class="primary-button" wire:click="crearEquipo" aria-haspopup="dialog">Nuevo equipo</button>
                </x-slot:actions>
            </x-page-header>
            BLADE, ['description' => 'Equipos & accesorios']);

        $view->assertSeeInOrder(['Gestión de inventario', 'Equipos', 'Equipos & accesorios', 'Nuevo equipo'])
            ->assertSee('wire:click="crearEquipo" aria-haspopup="dialog"', false)
            ->assertSee('pointer-events-none', false);
    }

    public function test_header_can_hide_decorations_and_omit_the_action_area(): void
    {
        $this->blade('<x-page-header title="Historial" section="Seguimiento" icon="history" :decorated="false" />')
            ->assertSee('Historial')
            ->assertDontSee('pointer-events-none', false)
            ->assertDontSee('page-header-actions', false);
    }
}
