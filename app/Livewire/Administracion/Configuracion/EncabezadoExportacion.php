<?php

namespace App\Livewire\Administracion\Configuracion;

use App\Services\Compartido\EncabezadoExportacion as Configuracion;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Encabezado de exportación')]
class EncabezadoExportacion extends Component
{
    use InteractsWithEncabezado;

    public function boot(): void
    {
        Gate::authorize(Configuracion::PERMISO);
    }

    public function mount(Configuracion $configuracion): void
    {
        $this->texto = implode("\n", $configuracion->leer()['lineas']);
    }

    public function guardar(Configuracion $configuracion): void
    {
        $this->validate();
        $lineas = $this->validarLineas();

        $configuracion->guardar($lineas, $this->logo);
        $this->texto = implode("\n", $lineas);
        $this->reset('logo');
        $this->dispatch('toast', type: 'success', title: 'Encabezado guardado', message: 'Las próximas exportaciones, incluidos los reportes y las hojas individuales de Taller, usarán el encabezado actualizado.');
    }

    public function render(Configuracion $configuracion): View
    {
        return view('livewire.administracion.configuracion.encabezado-exportacion', [
            'imagen' => $this->imagenPrevia($configuracion->leer()),
            'lineas' => array_slice($this->lineas(), 0, Configuracion::MAX_LINEAS),
        ]);
    }
}
