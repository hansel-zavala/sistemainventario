<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\User;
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
        $this->usuario()->unreadNotifications()->whereKey($id)->update(['read_at' => now()]);
    }

    public function marcarTodas(): void
    {
        $this->usuario()->unreadNotifications()->update(['read_at' => now()]);
    }

    public function render(): View
    {
        $usuario = $this->usuario();
        $pendientes = $usuario->unreadNotifications()->count();
        $avisos = null;
        if ($this->pagina > 0) {
            $avisos = $usuario->notifications()->orderByDesc('id')->simplePaginate(5, ['*'], 'avisos', $this->pagina);
        }

        return view('livewire.centro-notificaciones', compact('pendientes', 'avisos'));
    }
}
