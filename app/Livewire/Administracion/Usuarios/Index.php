<?php

namespace App\Livewire\Administracion\Usuarios;

use App\Livewire\NotificaOperaciones;
use App\Models\User;
use App\Services\Administracion\Auditorias\RegistrarAuditoria;
use App\Services\Administracion\Usuarios\ProtegerSuperadministrador;
use App\Services\Administracion\Usuarios\UsuariosTable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class Index extends Component
{
    use NotificaOperaciones;
    use WithPagination;

    public const COLUMNS = UsuariosTable::COLUMNS;

    public function boot(): void
    {
        Gate::authorize('usuarios.ver');
        abort_unless(Auth::user()?->puedeAdministrarSistema(), 403);
    }

    public array $visibleColumns = ['name', 'email', 'rol', 'activo'];

    public string $sortColumn = '';

    public string $sortDirection = '';

    public function setVisibleColumns(array $columns): void
    {
        $columns = array_values(array_intersect(array_keys(self::COLUMNS), array_filter($columns, 'is_string')));
        if ($columns !== []) {
            $this->visibleColumns = $columns;
        }
    }

    public function toggleColumn(string $column): void
    {
        abort_unless(array_key_exists($column, self::COLUMNS), 422);
        $this->setVisibleColumns(in_array($column, $this->visibleColumns, true)
            ? array_diff($this->visibleColumns, [$column])
            : [...$this->visibleColumns, $column]);
    }

    public function sortBy(string $column): void
    {
        abort_unless(array_key_exists($column, self::COLUMNS), 422);
        if ($this->sortColumn !== $column) {
            $this->sortColumn = $column;
            $this->sortDirection = 'asc';
        } elseif ($this->sortDirection === 'asc') {
            $this->sortDirection = 'desc';
        } else {
            $this->sortColumn = '';
            $this->sortDirection = '';
        }
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('buscar', 'rol', 'estado');
        $this->resetPage();
    }

    public function removeFilter(string $filter): void
    {
        abort_unless(in_array($filter, ['rol', 'estado'], true), 422);

        $this->reset($filter);
        $this->resetPage();
    }

    public string $buscar = '';

    public string $rol = '';

    public string $estado = '';

    #[Locked]
    public bool $mostrarModal = false;

    #[Locked]
    public ?int $usuarioId = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $rolUsuario = User::ROL_TECNICO;

    public bool $activoUsuario = true;

    public function crearUsuario(): void
    {
        Gate::authorize('usuarios.crear');
        $this->resetFormulario();

        $this->mostrarModal = true;
    }

    public function cerrarModal(): void
    {
        $this->mostrarModal = false;

        $this->resetValidation();

        $this->resetFormulario();
    }

    private function resetFormulario(): void
    {
        $this->usuarioId = null;
        $this->name = '';
        $this->email = '';
        $this->password = '';
        $this->password_confirmation = '';
        $this->rolUsuario = User::ROL_TECNICO;
        $this->activoUsuario = true;
    }

    public function editarUsuario(int $id): void
    {
        Gate::authorize('usuarios.editar');
        $usuario = User::with('roles')->findOrFail($id);
        abort_unless(Auth::user()?->puedeEditarUsuario($usuario), 403);

        $this->usuarioId = $usuario->id;
        $this->name = $usuario->name;
        $this->email = $usuario->email;
        $this->password = '';
        $this->password_confirmation = '';
        $this->rolUsuario = $usuario->rolPrincipal() ?? User::ROL_TECNICO;
        $this->activoUsuario = (bool) $usuario->activo;

        $this->resetValidation();

        $this->mostrarModal = true;
    }

    public function updatingBuscar(): void
    {
        $this->resetPage();
    }

    public function updatingRol(): void
    {
        $this->resetPage();
    }

    public function updatingEstado(): void
    {
        $this->resetPage();
    }

    protected function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:150',
            ],

            'email' => [
                'required',
                'email',
                'max:150',
                'unique:users,email,'.$this->usuarioId,
            ],

            'rolUsuario' => [
                'required',
                Rule::in(array_keys($this->rolesAsignables())),
            ],

            'activoUsuario' => [
                'boolean',
            ],
        ];
    }

    /** @return array<string, string> */
    private function rolesAsignables(): array
    {
        return Auth::user()?->esSuperadministradorActivo()
            ? User::ROLES_VISIBLES
            : [User::ROL_TECNICO => User::ROLES_VISIBLES[User::ROL_TECNICO]];
    }

    protected function passwordRules(): array
    {
        if ($this->usuarioId === null) {
            return [
                'password' => [
                    'required',
                    'string',
                    'min:8',
                    'confirmed',
                ],
            ];
        }

        return [
            'password' => [
                'nullable',
                'string',
                'min:8',
                'confirmed',
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'name.required' => 'El nombre es obligatorio.',
            'name.max' => 'El nombre no puede superar los 150 caracteres.',

            'email.required' => 'El correo electrónico es obligatorio.',
            'email.email' => 'Ingrese un correo electrónico válido.',
            'email.max' => 'El correo electrónico no puede superar los 150 caracteres.',
            'email.unique' => 'Este correo electrónico ya se encuentra registrado.',

            'password.required' => 'La contraseña es obligatoria.',
            'password.min' => 'La contraseña debe contener al menos 8 caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden.',

            'rolUsuario.required' => 'Debe seleccionar un rol.',
            'rolUsuario.in' => 'El rol seleccionado no es válido.',
        ];
    }

    public function guardarUsuario(): void
    {
        Gate::authorize($this->usuarioId === null ? 'usuarios.crear' : 'usuarios.editar');
        if ($this->usuarioId === null && ! $this->activoUsuario) {
            Gate::authorize('usuarios.desactivar');
        }
        $this->email = strtolower(trim($this->email));
        $this->validarFormulario(
            array_merge(
                $this->rules(),
                $this->passwordRules()
            )
        );

        $esCreacion = $this->usuarioId === null;

        $mensaje = DB::transaction(function () use ($esCreacion): ?string {
            ProtegerSuperadministrador::bloquearRol();
            $responsable = User::query()->find(Auth::id());
            abort_unless($responsable?->puedeAdministrarSistema(), 403);
            abort_unless($responsable->esSuperadministradorActivo() || $this->rolUsuario === User::ROL_TECNICO, 403);

            /* Crear usuario */

            if ($esCreacion) {

                $usuario = User::create([
                    'name' => trim($this->name),
                    'email' => $this->email,
                    'password' => $this->password,
                    'activo' => $this->activoUsuario,
                ]);

                $usuario->syncRoles([$this->rolUsuario]);

                /* Registrar creación sin incluir contraseña. */
                RegistrarAuditoria::creacion($usuario, [
                    'name',
                    'email',
                    'activo',
                ]);

                /* Registrar asignación inicial del rol. */
                RegistrarAuditoria::cambioRol(
                    $usuario,
                    'Sin rol',
                    $this->rolUsuario
                );

                return $this->activoUsuario ? 'Usuario creado correctamente.' : 'Usuario creado con la cuenta inactiva.';
            }

            /* Obtener y bloquear usuario durante la edición */

            $usuario = User::query()
                ->whereKey($this->usuarioId)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($responsable->puedeEditarUsuario($usuario), 403);

            $estadoCambiado = $usuario->activo !== $this->activoUsuario;
            if ($estadoCambiado) {
                Gate::authorize($this->activoUsuario ? 'usuarios.activar' : 'usuarios.desactivar');
            }
            if ($this->password !== '') {
                Gate::authorize('usuarios.cambiar-contrasena');
            }

            $rolAnterior = $usuario->getRoleNames()->implode(', ') ?: 'Sin rol';
            $rolCambiado = ! $usuario->hasExactRoles([$this->rolUsuario], 'web');
            $correo = $this->email;

            if (! $responsable->esSuperadministradorActivo() && ($usuario->email !== $correo || $this->password !== '')) {
                abort_unless($usuario->getAllPermissions()->diff($responsable->getAllPermissions())->isEmpty(), 403);
            }

            /* Impedir autodesactivación */

            if (
                $usuario->id === Auth::id()
                && ! $this->activoUsuario
            ) {
                throw ValidationException::withMessages([
                    'activoUsuario' => 'No puede desactivar su propio usuario.',
                ]);
            }

            if (! $this->activoUsuario || $this->rolUsuario !== User::ROL_SUPERADMINISTRADOR) {
                ProtegerSuperadministrador::comprobarBaja($usuario, $this->activoUsuario ? 'rolUsuario' : 'activoUsuario');
            }

            /* Actualizar únicamente datos administrativos */

            $usuario->fill([
                'name' => trim($this->name),
                'email' => $correo,
                'activo' => $this->activoUsuario,
            ]);

            $datosCambiados = RegistrarAuditoria::guardarActualizacion($usuario);

            /* Actualizar rol cuando haya cambiado */

            if ($rolCambiado) {
                Gate::authorize('usuarios.gestionar-roles');
                $usuario->syncRoles([$this->rolUsuario]);

                RegistrarAuditoria::cambioRol(
                    $usuario,
                    $rolAnterior,
                    $this->rolUsuario
                );
            }

            /* Cambiar contraseña si se proporcionó una nueva */

            if ($this->password !== '') {

                $usuario->password = $this->password;
                $usuario->save();

                RegistrarAuditoria::cambioContrasena($usuario);
            }

            return match (true) {
                $estadoCambiado => $this->activoUsuario ? 'Usuario activado correctamente.' : 'Usuario desactivado correctamente.',
                $rolCambiado => 'Se actualizó la cuenta con el rol '.User::ROLES_VISIBLES[$this->rolUsuario].'.',
                $this->password !== '' => 'Se actualizaron la cuenta y su contraseña.',
                $datosCambiados => 'Usuario actualizado correctamente.',
                default => null,
            };
        }, 3);

        $this->cerrarModal();
        $this->resetPage();
        $this->notificarResultado('Usuarios', $mensaje ?? 'La cuenta sigue sin cambios.', $mensaje === null ? 'info' : 'success');
    }

    public function render(): View
    {
        if ($this->mostrarModal) {
            Gate::authorize($this->usuarioId === null ? 'usuarios.crear' : 'usuarios.editar');
        }

        $usuarios = app(UsuariosTable::class)->query([
            'buscar' => $this->buscar,
            'rol' => $this->rol,
            'estado' => $this->estado,
            'sortColumn' => $this->sortColumn,
            'sortDirection' => $this->sortDirection,
        ])->paginate(10);

        $rolesAsignables = $this->rolesAsignables();

        return view(
            'livewire.administracion.usuarios.index',
            compact('usuarios', 'rolesAsignables')
        );
    }
}
