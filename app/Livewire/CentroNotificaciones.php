<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\User;
use App\Services\Notificaciones\AlertasAutomaticas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CentroNotificaciones extends Component
{
    #[Locked]
    public int $cuentaId;

    #[Locked]
    public int $pagina = 0;

    #[Locked]
    public bool $editando = false;

    #[Locked]
    public string $ultimaAlerta = '';

    /** @var array<string, bool> */
    public array $preferencias = [];

    private bool $actualizando = false;

    public function mount(): void
    {
        $this->cuentaId = (int) auth()->id();
    }

    private function usuario(): User
    {
        $usuario = auth()->user();
        abort_unless($usuario instanceof User && $usuario->activo && $usuario->id === $this->cuentaId, 403);

        return $usuario;
    }

    public function abrir(): void
    {
        $this->cancelarPreferencias();
        $usuario = $this->usuario();
        rescue(fn () => app(AlertasAutomaticas::class)->sincronizar($usuario), function (): void {
            $this->dispatch('toast', type: 'warning', title: 'Alertas sin actualizar',
                message: 'Se muestra el historial guardado. Vuelve a abrir la campana para reintentar.');
        });
        $this->pagina = 1;
    }

    public function cerrar(): void
    {
        $this->cancelarPreferencias();
        $this->pagina = 0;
    }

    public function actualizar(): void
    {
        $this->actualizando = true;
    }

    public function editarPreferencias(): void
    {
        $usuario = $this->usuario();
        $this->preferencias = [];
        foreach (app(AlertasAutomaticas::class)->opciones($usuario) as $clave => $etiqueta) {
            $this->preferencias[$clave] = $usuario->recibeNotificacion($clave);
        }
        $this->editando = true;
    }

    public function cancelarPreferencias(): void
    {
        $this->resetValidation();
        $this->preferencias = [];
        $this->editando = false;
    }

    public function guardarPreferencias(): void
    {
        $usuario = $this->usuario();
        $claves = array_keys(app(AlertasAutomaticas::class)->opciones($usuario));
        $datos = $this->validate([
            'preferencias' => ['required', 'array:'.implode(',', $claves), 'size:'.count($claves)],
            'preferencias.*' => ['required', 'boolean'],
        ]);

        $usuario->notification_preferences = array_replace(
            $usuario->notification_preferences ?? [], array_map('boolval', $datos['preferencias'])
        );
        if (! $usuario->save()) {
            $this->addError('preferencias', 'No se pudieron guardar los cambios.');

            return;
        }

        $this->abrir();
        $this->dispatch('toast', type: 'info', title: 'Preferencias guardadas', message: 'Se actualizaron tus notificaciones.');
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
        $resumen = $alertas->visibles($usuario, true)->reorder()->toBase()
            ->selectRaw("COUNT(*) as total, MAX(CASE WHEN type LIKE 'alerta:%' THEN id END) as ultima")
            ->first();
        $pendientes = (int) $resumen->total;
        if ($resumen->ultima !== null && strcmp($resumen->ultima, $this->ultimaAlerta) > 0) {
            $this->ultimaAlerta = $resumen->ultima;
            if ($this->actualizando && ! $this->editando && $usuario->recibeNotificacion('emergentes')) {
                $nueva = $alertas->visibles($usuario, true)->find($this->ultimaAlerta);
                if ($nueva) {
                    $this->dispatch('toast', id: $nueva->id, type: 'warning', title: $nueva->data['title'], message: $nueva->data['message']);
                }
            }
        }

        $opciones = $this->editando ? $alertas->opciones($usuario) : [];
        $avisos = null;
        if ($this->pagina > 0 && ! $this->editando) {
            $avisos = $alertas->visibles($usuario)->orderByDesc('id')->simplePaginate(5, ['*'], 'avisos', $this->pagina);
        }

        return view('livewire.centro-notificaciones', compact('pendientes', 'avisos', 'opciones'));
    }
}
