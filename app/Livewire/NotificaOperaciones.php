<?php

declare(strict_types=1);

namespace App\Livewire;

trait NotificaOperaciones
{
    private bool $validandoFormulario = false;

    protected function validarFormulario(?array $reglas = null, array $mensajes = [], array $atributos = []): void
    {
        $this->validandoFormulario = true;
        $this->validate($reglas, $mensajes, $atributos);
    }

    public function rendering(): void
    {
        if (! $this->validandoFormulario || $this->getErrorBag()->isEmpty()) {
            return;
        }

        $errores = $this->getErrorBag();
        $this->dispatch('toast', type: 'warning', title: 'Revisa el formulario',
            message: $errores->count() === 1 ? $errores->first() : 'Corrige los campos señalados antes de guardar.');
    }

    protected function notificarExito(string $titulo, string $mensaje): void
    {
        $this->validandoFormulario = false;
        $this->dispatch('toast', type: 'success', title: $titulo, message: $mensaje);
    }

    protected function notificarCatalogo(string $tipo, bool $vinculado = false): void
    {
        $mensaje = match ($tipo) {
            'categoria' => 'Categoría creada y seleccionada correctamente.',
            'departamento' => 'Departamento creado y seleccionado correctamente.',
            'unidad_medida' => 'Unidad de medida creada y seleccionada correctamente.',
            'marca' => $vinculado ? 'Marca vinculada y seleccionada correctamente.' : 'Marca creada y seleccionada correctamente.',
            'tipo_equipo' => $vinculado ? 'Tipo de equipo vinculado y seleccionado correctamente.' : 'Tipo de equipo creado y seleccionado correctamente.',
        };

        $this->notificarExito('Catálogo actualizado', $mensaje);
    }
}
