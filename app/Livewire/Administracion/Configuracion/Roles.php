<?php

declare(strict_types=1);

namespace App\Livewire\Administracion\Configuracion;

use App\Models\User;
use App\Services\Administracion\Permisos\AdministrarPermisos;
use App\Services\Administracion\Permisos\CatalogoPermisos;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

#[Layout('components.layouts.app')]
#[Title('Roles y permisos')]
class Roles extends EditorPermisos
{
    #[Locked]
    public string $rol = User::ROL_ADMINISTRADOR;

    public function boot(AdministrarPermisos $servicio): void
    {
        abort_unless(Auth::user()?->esSuperadministradorActivo(), 403);
        $this->servicio = $servicio;
    }

    public function seleccionarRol(string $rol): void
    {
        abort_unless(isset(User::ROLES_VISIBLES[$rol]), 403);
        $this->cancelar();
        $this->limpiarFiltros();
        $this->rol = $rol;
    }

    protected function estado(): array
    {
        return $this->servicio->consultarRol($this->rol);
    }

    protected function guardar(array $agregar, array $retirar): string
    {
        $this->servicio->actualizarRol($this->rol, $agregar, $retirar);

        return 'Se actualizaron los permisos del rol '.User::ROLES_VISIBLES[$this->rol].'.';
    }

    public function render(): View
    {
        $roles = [];
        foreach (User::ROLES_VISIBLES as $rol => $nombre) {
            $roles[$rol] = $this->servicio->consultarRol($rol) + ['nombre' => $nombre];
        }
        $estado = $roles[$this->rol];
        $total = count(CatalogoPermisos::todos());

        return view('livewire.administracion.configuracion.roles', [
            'roles' => $roles,
            'estado' => $estado,
            'total' => $total,
            'grupos' => $this->grupos($estado),
            'modulos' => $this->modulos(),
        ]);
    }
}
