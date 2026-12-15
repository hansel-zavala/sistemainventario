<?php

declare(strict_types=1);

namespace App\Livewire\Dashboard;

use App\Services\Dashboard\ActividadHistorica;
use App\Services\Dashboard\RegistroWidgets;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Actividad extends Component
{
    public string $periodo;

    public function placeholder(): View
    {
        $widgets = app(RegistroWidgets::class)->disponibles(auth()->user());

        return view('livewire.dashboard.cargando-actividad', compact('widgets'));
    }

    public function mount(): void
    {
        $this->periodo = config('dashboard.periodo');
    }

    public function render(RegistroWidgets $registro, ActividadHistorica $actividad): View
    {
        $usuario = auth()->user();
        $widgets = $registro->disponibles($usuario);
        $graficos = array_intersect_key($widgets, array_flip(['movimientos', 'prestamos']));
        abort_if($graficos === [], 403);

        return view('livewire.dashboard.actividad', [
            ...$actividad->consultar($this->periodo, array_keys($graficos)),
            'graficos' => $graficos,
            'conActuales' => isset($widgets['disponibilidad']) || isset($widgets['taller']),
            'periodos' => ActividadHistorica::PERIODOS,
            'reportes' => $usuario->can(['reportes.ver', 'reportes.movimientos']),
        ]);
    }
}
