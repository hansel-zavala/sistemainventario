<?php

declare(strict_types=1);

namespace App\Livewire\Reportes;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class Preferencias extends Component
{
    public string $formato = 'pdf';

    public bool $resumen = false;

    public int $pagina = 15;

    public bool $compacta = false;

    public string $fecha = '24';

    public bool $guardado = false;

    public function mount(): void
    {
        $this->fill(array_intersect_key(auth()->user()->report_preferences ?? [], array_flip(['formato', 'resumen', 'pagina', 'compacta', 'fecha'])));
    }

    public function guardar(): void
    {
        $usuario = auth()->user();
        abort_unless($usuario->can('reportes.ver'), 403);
        $datos = $this->validate(['formato' => 'required|in:pdf,excel', 'resumen' => 'boolean', 'pagina' => 'in:10,15,25,50', 'compacta' => 'boolean', 'fecha' => 'in:12,24']);
        $usuario->report_preferences = [...($usuario->report_preferences ?? []), ...$datos];
        $usuario->save();
        $this->guardado = true;
    }

    public function render(): View
    {
        return view('livewire.reportes.preferencias');
    }
}
