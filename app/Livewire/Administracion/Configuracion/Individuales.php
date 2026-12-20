<?php

declare(strict_types=1);

namespace App\Livewire\Administracion\Configuracion;

use App\Models\User;
use App\Services\Administracion\Permisos\AdministrarPermisos;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Permisos individuales')]
class Individuales extends EditorPermisos
{
    use WithPagination;

    #[Locked]
    public ?int $usuarioId = null;

    public string $buscarUsuario = '';

    public string $rolUsuario = '';

    public string $estadoUsuario = '';

    public string $adicionales = '';

    public function boot(AdministrarPermisos $servicio): void
    {
        abort_unless(Auth::user()?->puedeGestionarPermisosIndividuales(), 403);
        $this->servicio = $servicio;
    }

    public function mount(): void
    {
        $this->usuarioId = $this->usuarios()->value('id');
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['buscarUsuario', 'rolUsuario', 'estadoUsuario', 'adicionales'], true)) {
            $this->resetPage();
        }
    }

    public function limpiarUsuarios(): void
    {
        $this->reset('buscarUsuario', 'rolUsuario', 'estadoUsuario', 'adicionales');
        $this->resetPage();
    }

    public function seleccionarUsuario(int $id): void
    {
        $this->servicio->consultarUsuario($id);
        $this->cancelar();
        $this->limpiarFiltros();
        $this->usuarioId = $id;
    }

    public function revisarRestablecimiento(): void
    {
        $estado = $this->estado();
        abort_unless($estado['puedeRestablecer'] && $this->cambios === [], 403);
        $this->resetValidation();
        $this->version = $this->huella($estado);
        $this->confirmacion = 'restablecer';
    }

    protected function estado(): array
    {
        abort_if($this->usuarioId === null, 403);
        $estado = $this->servicio->consultarUsuario($this->usuarioId);
        $estado['habilitados'] = array_unique([...$estado['directos'], ...$estado['heredados']]);

        return $estado;
    }

    protected function guardar(array $agregar, array $retirar): string
    {
        if ($this->confirmacion === 'restablecer') {
            $this->servicio->restablecerUsuario($this->usuarioId);

            return 'Se restablecieron los permisos individuales. La cuenta conserva los permisos de su rol.';
        }

        $this->servicio->actualizarUsuario($this->usuarioId, $agregar, $retirar);

        return 'Se actualizaron los permisos individuales del usuario.';
    }

    /** @return Builder<User> */
    private function usuarios(): Builder
    {
        $superadmin = Auth::user()->esSuperadministradorActivo();
        $consulta = User::query()->whereKeyNot(Auth::id())
            ->whereHas('roles', fn (Builder $roles) => $roles->where('guard_name', 'web')
                ->whereIn('name', $superadmin ? [User::ROL_TECNICO, User::ROL_ADMINISTRADOR] : [User::ROL_TECNICO]))
            ->whereDoesntHave('roles', fn (Builder $roles) => $roles->where('name', User::ROL_SUPERADMINISTRADOR));

        if (! $superadmin) {
            $consulta->has('roles', '=', 1);
        }
        if (trim($this->buscarUsuario) !== '') {
            $texto = '%'.trim($this->buscarUsuario).'%';
            $consulta->where(fn (Builder $query) => $query->where('name', 'like', $texto)->orWhere('email', 'like', $texto));
        }
        if ($this->rolUsuario !== '') {
            $consulta->whereHas('roles', fn (Builder $roles) => $roles->where('name', $this->rolUsuario));
        }
        if ($this->estadoUsuario !== '') {
            $consulta->where('activo', $this->estadoUsuario === 'activo');
        }
        if ($this->adicionales !== '') {
            $consulta->has('permissions', $this->adicionales === 'con' ? '>' : '=', 0);
        }

        $consulta->orderBy('name')->orderBy('id');

        return $consulta;
    }

    public function render(): View
    {
        $estado = $this->usuarioId === null ? null : $this->estado();
        $seleccionado = $estado ? User::with('roles')->findOrFail($this->usuarioId) : null;

        return view('livewire.administracion.configuracion.individuales', [
            'usuarios' => $this->usuarios()->with('roles')->withCount('permissions')->paginate(6),
            'seleccionado' => $seleccionado,
            'estado' => $estado,
            'grupos' => $estado ? $this->grupos($estado) : [],
            'modulos' => $this->modulos(),
        ]);
    }
}
