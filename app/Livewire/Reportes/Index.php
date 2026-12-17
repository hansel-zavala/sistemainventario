<?php

declare(strict_types=1);

namespace App\Livewire\Reportes;

use App\Livewire\NotificaOperaciones;
use App\Services\Reportes\CatalogoReportes;
use App\Services\Reportes\HistorialReportes;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class Index extends Component
{
    use NotificaOperaciones;

    public string $buscar = '';

    public string $categoria = '';

    public function limpiar(): void
    {
        $this->reset('buscar', 'categoria');
    }

    public function favorito(string $tipo, CatalogoReportes $catalogo): void
    {
        $usuario = auth()->user();
        $reporte = $catalogo->obtener($usuario, $tipo);
        $preferencias = $usuario->report_preferences ?? [];
        $lista = $preferencias['favoritos'] ?? [];
        $quitar = in_array($tipo, $lista, true);
        $preferencias['favoritos'] = $quitar ? array_values(array_diff($lista, [$tipo])) : [...$lista, $tipo];
        $usuario->report_preferences = $preferencias;
        if ($usuario->save()) {
            $this->notificarExito($quitar ? 'Quitado de favoritos' : 'Agregado a favoritos', $reporte->nombre);
        } else {
            $this->notificarResultado('Favoritos', 'No se pudo actualizar la lista de favoritos.', 'error');
        }
    }

    public function render(CatalogoReportes $catalogo, HistorialReportes $historial): View
    {
        $usuario = auth()->user();
        $disponibles = $catalogo->disponibles($usuario);
        $favoritos = array_intersect_key($disponibles, array_flip($usuario->report_preferences['favoritos'] ?? []));
        $soloFavoritos = $this->categoria === 'favoritos';
        $recientes = $usuario->can('reportes.historial') && $this->categoria === '' && $this->buscar === ''
            ? $historial->visibles($usuario, $disponibles, true)->where('status', 'generado')->latest('id')->limit(3)->get() : collect();

        return view('livewire.reportes.index', [
            'total' => count($disponibles),
            'categorias' => array_intersect_key(CatalogoReportes::CATEGORIAS, array_flip(array_column($disponibles, 'categoria'))),
            'reportes' => $catalogo->buscar($soloFavoritos ? $favoritos : $disponibles, $soloFavoritos ? '' : $this->categoria, $this->buscar),
            'favoritos' => $favoritos, 'recientes' => $recientes, 'disponibles' => $disponibles, 'historial' => $historial,
        ]);
    }
}
