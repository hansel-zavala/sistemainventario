<?php

declare(strict_types=1);

namespace App\Livewire\Reportes;

use App\Services\Reportes\CatalogoReportes;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class Index extends Component
{
    public string $buscar = '';

    public string $categoria = '';

    public function limpiar(): void
    {
        $this->reset('buscar', 'categoria');
    }

    public function render(CatalogoReportes $catalogo): View
    {
        $disponibles = $catalogo->disponibles(auth()->user());

        return view('livewire.reportes.index', [
            'total' => count($disponibles),
            'categorias' => array_intersect_key(CatalogoReportes::CATEGORIAS, array_flip(array_column($disponibles, 'categoria'))),
            'reportes' => $catalogo->buscar($disponibles, $this->categoria, $this->buscar),
        ]);
    }
}
