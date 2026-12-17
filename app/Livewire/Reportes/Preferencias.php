<?php

declare(strict_types=1);

namespace App\Livewire\Reportes;

use App\Livewire\NotificaOperaciones;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Preferencias extends Component
{
    use NotificaOperaciones;

    public string $formato = 'pdf';

    public bool $resumen = false;

    public int $pagina = 15;

    public bool $compacta = false;

    public string $fecha = '24';

    public function mount(): void
    {
        $this->fill(array_intersect_key(auth()->user()->report_preferences ?? [], array_flip(['formato', 'resumen', 'pagina', 'compacta', 'fecha'])));
    }

    public function guardar(): void
    {
        $usuario = auth()->user();
        abort_unless($usuario->can('reportes.ver'), 403);
        $datos = $this->validarFormulario([
            'formato' => 'required|in:pdf,excel',
            'resumen' => 'boolean',
            'pagina' => 'in:10,15,25,50',
            'compacta' => 'boolean',
            'fecha' => 'in:12,24',
        ], [
            'formato.required' => 'Selecciona el formato preferido.',
            'formato.in' => 'Selecciona PDF o Excel.',
            'pagina.in' => 'Selecciona una cantidad de filas disponible.',
            'fecha.in' => 'Selecciona el formato de 12 o 24 horas.',
        ]);
        $usuario->report_preferences = [...($usuario->report_preferences ?? []), ...$datos];
        if ($usuario->save()) {
            $this->notificarExito('Preferencias guardadas', 'Se actualizaron tus preferencias de reportes.');
        } else {
            $this->notificarResultado('Preferencias de reportes', 'No se pudieron guardar las preferencias.', 'error');
        }
    }

    public function render(): View
    {
        return view('livewire.reportes.preferencias');
    }
}
