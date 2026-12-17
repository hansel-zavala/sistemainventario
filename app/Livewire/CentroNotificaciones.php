<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\User;
use App\Services\AlertasAutomaticas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CentroNotificaciones extends Component
{
    #[Locked]
    public int $pagina = 0;

    private function usuario(): User
    {
        $usuario = auth()->user();
        abort_unless($usuario instanceof User && $usuario->activo, 403);

        return $usuario;
    }

    public function abrir(): void
    {
        $usuario = $this->usuario();
        rescue(fn () => app(AlertasAutomaticas::class)->sincronizar($usuario), function (): void {
            $this->dispatch('toast', type: 'warning', title: 'Alertas sin actualizar',
                message: 'Se muestra el historial guardado. Vuelve a abrir la campana para reintentar.');
        });
        $this->pagina = 1;
    }

    public function cambiarPagina(int $pagina): void
    {
        if ($pagina > 0 && abs($this->pagina - $pagina) === 1) {
            $this->pagina = $pagina;
        }
    }

    public function marcarLeida(string $id): void
    {
        app(AlertasAutomaticas::class)->visibles($this->usuario(), true)->whereKey($id)->update(['read_at' => now()]);
    }

    public function marcarTodas(): void
    {
        app(AlertasAutomaticas::class)->visibles($this->usuario(), true)->update(['read_at' => now()]);
    }

    public function render(): View
    {
        $usuario = $this->usuario();
        $alertas = app(AlertasAutomaticas::class);
        $pendientes = $alertas->visibles($usuario, true)->count();
        $avisos = null;
        if ($this->pagina > 0) {
            $avisos = $alertas->visibles($usuario)->orderByDesc('id')->simplePaginate(5, ['*'], 'avisos', $this->pagina);
        }

        return view('livewire.centro-notificaciones', compact('pendientes', 'avisos'));
    }
}
