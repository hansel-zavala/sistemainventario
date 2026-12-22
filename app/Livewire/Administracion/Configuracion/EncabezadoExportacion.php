<?php

namespace App\Livewire\Administracion\Configuracion;

use App\Services\Compartido\CatalogoExportaciones;
use App\Services\Compartido\DisenoExportaciones;
use App\Services\Compartido\EncabezadoExportacion as Configuracion;
use App\Services\Compartido\OpcionesDisenoExportaciones;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Diseño de exportaciones')]
class EncabezadoExportacion extends Component
{
    use InteractsWithEncabezado;

    /** @var array<string, mixed> */
    public array $encabezado = [];

    public bool $eliminarLogo = false;

    #[Locked]
    public bool $restaurando = false;

    public function boot(): void
    {
        Gate::authorize(Configuracion::PERMISO);
    }

    public function mount(DisenoExportaciones $diseno): void
    {
        $this->cargar($diseno->leer()['encabezado']);
    }

    /** @param array<string, mixed> $encabezado */
    private function cargar(array $encabezado): void
    {
        $this->texto = implode("\n", $encabezado['lineas']);
        unset($encabezado['lineas']);
        $this->encabezado = $encabezado;
        $this->reset('logo', 'eliminarLogo', 'restaurando');
        $this->resetValidation();
    }

    public function descartar(DisenoExportaciones $diseno): void
    {
        $this->cargar($diseno->leer()['encabezado']);
        $this->dispatch('diseno-sincronizado');
    }

    public function restablecer(DisenoExportaciones $diseno, Configuracion $configuracion): void
    {
        $this->cargar(OpcionesDisenoExportaciones::INICIALES['encabezado']);
        $this->eliminarLogo = $configuracion->leer()['personalizado'];
        $this->restaurando = $this->eliminarLogo || $diseno->leer() !== OpcionesDisenoExportaciones::INICIALES;
        $this->dispatch('diseno-restablecido');
        $this->dispatch('toast', type: 'info', title: 'Valores predeterminados', message: 'Revisa el diseño antes de guardar los cambios.');
    }

    public function quitarLogo(): void
    {
        $this->reset('logo');
        $this->eliminarLogo = true;
        $this->resetValidation('logo');
        $this->dispatch('logo-retirado');
    }

    public function guardar(DisenoExportaciones $diseno): void
    {
        $this->validate();
        $lineas = preg_split('/\R/u', $this->texto) ?: [];
        if (trim($this->texto) === '') {
            $this->addError('lineas', 'Escribe al menos una línea para el encabezado.');

            return;
        }

        $datos = $this->restaurando ? OpcionesDisenoExportaciones::INICIALES : $diseno->leer();
        $datos['encabezado'] = ['lineas' => $lineas] + $this->encabezado;
        if ($this->restaurando && $datos === OpcionesDisenoExportaciones::INICIALES && ! $this->logo) {
            $diseno->restablecer();
        } else {
            $diseno->guardar($datos, $this->logo, $this->eliminarLogo && ! $this->logo);
        }

        $this->descartar($diseno);
        $this->dispatch('toast', type: 'success', title: 'Cambios guardados', message: 'La configuración del diseño de exportaciones se ha guardado correctamente.');
    }

    public function render(Configuracion $configuracion, CatalogoExportaciones $catalogo, DisenoExportaciones $diseno): View
    {
        $guardado = $configuracion->leer();
        $opciones = $this->restaurando ? OpcionesDisenoExportaciones::INICIALES : $diseno->leer();

        return view('livewire.administracion.configuracion.encabezado-exportacion', [
            'imagen' => Configuracion::imagen($guardado),
            'personalizado' => $guardado['personalizado'],
            'documentos' => collect($catalogo->todas())->groupBy('grupo', preserveKeys: true),
            'opciones' => $opciones,
        ]);
    }
}
