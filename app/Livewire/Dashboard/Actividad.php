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
        $panel = app(RegistroWidgets::class)->para(auth()->user());

        return view('livewire.dashboard.cargando-actividad', [
            'graficos' => $panel['historicos'],
            'conActuales' => $panel['actuales'] !== [],
        ]);
    }

    public function render(RegistroWidgets $registro, ActividadHistorica $actividad): View
    {
        $usuario = auth()->user();
        $panel = $registro->para($usuario);
        $graficos = $panel['historicos'];
        abort_if($graficos === [], 403);
        $this->periodo ??= $panel['periodo'];

        return view('livewire.dashboard.actividad', [
            ...$actividad->consultar($this->periodo, array_keys($graficos)),
            'graficos' => $graficos,
            'conActuales' => $panel['actuales'] !== [],
            'tipoGrafico' => $panel['grafico_movimientos'],
            'periodos' => ActividadHistorica::PERIODOS,
            'reportes' => $usuario->can(['reportes.ver', 'reportes.movimientos']),
        ]);
    }
}
