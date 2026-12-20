<?php

declare(strict_types=1);

namespace App\Livewire\Dashboard;

use App\Services\Dashboard\RegistroWidgets;
use App\Services\Movimientos\HistorialMovimientosTable;
use App\Services\Reportes\OpcionesMovimiento;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Livewire\Component;

class Recientes extends Component
{
    public string $filtro = 'todas';

    public bool $ampliado = false;

    public function placeholder(): View
    {
        return view('livewire.dashboard.cargando-recientes');
    }

    public function render(RegistroWidgets $registro, HistorialMovimientosTable $historial): View
    {
        $usuario = auth()->user();
        $panel = $registro->para($usuario);
        $widget = $panel['widgets']['actividad'] ?? null;
        abort_if($widget === null, 403);

        $movimientos = in_array('historial', $widget['fuentes'], true);
        $taller = array_diff($widget['fuentes'], ['historial']) !== [];
        $filtros = ['todas' => 'Todas'];
        if ($movimientos && $taller) {
            $filtros += ['movimientos' => 'Inventario y movimientos', 'taller' => 'Taller'];
        }
        abort_unless(isset($filtros[$this->filtro]), 422);

        $origenes = OpcionesMovimiento::origenesHistorial($usuario);
        $tipos = array_keys(array_filter($origenes, fn (string $modulo): bool => str_starts_with($modulo, 'taller.')
            ? $taller && $this->filtro !== 'movimientos'
            : $movimientos && $this->filtro !== 'taller'));
        $maximo = RegistroWidgets::MAXIMO_ACTIVIDAD;
        $limite = $this->ampliado ? $maximo : $panel['limite_actividad'];
        try {
            $eventos = $historial->recientes($tipos, $limite + 1);
        } catch (QueryException $error) {
            report($error);
            $eventos = null;
        }

        return view('livewire.dashboard.recientes', [
            'titulo' => $widget['nombre'], 'filtros' => $filtros, 'historial' => $movimientos,
            'eventos' => $eventos === null ? null : array_slice($eventos, 0, $limite),
            'maximo' => $maximo,
            'hayMas' => $limite < $maximo && count($eventos ?? []) > $limite, 'tipos' => HistorialMovimientosTable::TYPES,
        ]);
    }
}
