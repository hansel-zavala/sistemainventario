<?php

namespace App\Livewire\Catalogos\Departamentos;

use App\Livewire\NotificaOperaciones;
use App\Models\Departamento;
use App\Services\Administracion\Auditorias\RegistrarAuditoria;
use App\Services\Catalogos\DepartamentosTable;
use App\Services\Compartido\ConfirmarCambioEstado;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class Index extends Component
{
    use NotificaOperaciones;
    use WithPagination;

    public const COLUMNS = DepartamentosTable::COLUMNS;

    public array $visibleColumns = ['nombre', 'sigla', 'creado_por', 'activo'];

    public string $sortColumn = '';

    public string $sortDirection = '';

    public function boot(): void
    {
        Gate::authorize('catalogos.departamentos.ver');
    }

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
        $this->reset('buscar', 'filtroEstado');
        $this->resetPage();
    }

    public function removeStatusFilter(): void
    {
        $this->reset('filtroEstado');
        $this->resetPage();
    }

    public string $buscar = '';

    public string $filtroEstado = '';

    #[Locked]
    public bool $mostrarModal = false;

    #[Locked]
    public ?int $departamentoId = null;

    public string $nombre = '';

    public string $sigla = '';

    public bool $activoDepartamento = true;

    public function updatingBuscar(): void
    {
        $this->resetPage();
    }

    public function updatingFiltroEstado(): void
    {
        $this->resetPage();
    }

    public function crearDepartamento(): void
    {
        Gate::authorize('catalogos.departamentos.crear');
        $this->resetFormulario();

        $this->mostrarModal = true;
    }

    public function editarDepartamento(int $id): void
    {
        Gate::authorize('catalogos.departamentos.editar');
        $departamento = Departamento::findOrFail($id);

        $this->departamentoId = $departamento->id;
        $this->nombre = $departamento->nombre;
        $this->sigla = $departamento->sigla ?? '';
        $this->activoDepartamento = $departamento->activo;

        $this->resetValidation();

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
        $this->departamentoId = null;
        $this->nombre = '';
        $this->sigla = '';
        $this->activoDepartamento = true;
    }

    protected function rules(): array
    {
        return [
            'nombre' => [
                'required',
                'string',
                'max:150',
            ],

            'sigla' => [
                'nullable',
                'string',
                'max:20',
            ],

            'activoDepartamento' => [
                'boolean',
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'nombre.required' => 'El nombre del departamento es obligatorio.',

            'nombre.max' => 'El nombre no puede superar los 150 caracteres.',

            'sigla.max' => 'La sigla no puede superar los 20 caracteres.',
        ];
    }

    public function guardarDepartamento(): void
    {
        Gate::authorize($this->departamentoId === null ? 'catalogos.departamentos.crear' : 'catalogos.departamentos.editar');
        if ($this->departamentoId === null && ! $this->activoDepartamento) {
            Gate::authorize('catalogos.departamentos.desactivar');
        }
        $this->validarFormulario();

        $nombreNormalizado = trim($this->nombre);
        $siglaNormalizada = trim($this->sigla);

        $esCreacion = $this->departamentoId === null;

        $guardado = DB::transaction(function () use (
            $nombreNormalizado,
            $siglaNormalizada,
            $esCreacion
        ) {

            /* Obtener y bloquear el departamento durante la edición */

            $departamento = null;

            if (! $esCreacion) {
                $departamento = Departamento::query()
                    ->whereKey($this->departamentoId)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            /* Validar nombres duplicados */

            $duplicado = Departamento::query()
                ->whereRaw(
                    'LOWER(TRIM(nombre)) = ?',
                    [mb_strtolower($nombreNormalizado)]
                )
                ->when(
                    ! $esCreacion,
                    fn ($query) => $query->where(
                        'id',
                        '!=',
                        $this->departamentoId
                    )
                )
                ->exists();

            if ($duplicado) {
                return false;
            }

            /* Preparar datos generales */

            $datos = [
                'nombre' => $nombreNormalizado,

                'sigla' => $siglaNormalizada !== ''
                    ? strtoupper($siglaNormalizada)
                    : null,

                'activo' => $this->activoDepartamento,
            ];

            /* Crear departamento */

            if ($esCreacion) {
                $datos['creado_por'] = Auth::id();
                $departamento = Departamento::create($datos);
                RegistrarAuditoria::creacion($departamento, [
                    'nombre',
                    'sigla',
                    'activo',
                ]);
            } else {
                if ((bool) $departamento->activo !== (bool) $datos['activo']) {
                    Gate::authorize($datos['activo'] ? 'catalogos.departamentos.activar' : 'catalogos.departamentos.desactivar');
                }
                $departamento->fill($datos);
                RegistrarAuditoria::guardarActualizacion($departamento);
            }

            return true;
        }, 3);

        /* Mensajes y cierre */

        if (! $guardado) {
            $this->addError(
                'nombre',
                'Ya existe un departamento con este nombre.'
            );

            return;
        }

        $this->notificarExito(
            $esCreacion ? 'Registro creado' : 'Cambios guardados',
            $esCreacion ? 'Departamento creado correctamente.' : 'Departamento actualizado correctamente.'
        );

        $this->cerrarModal();
        $this->resetPage();
    }

    public function cambiarEstado(int $id, bool $activoEsperado): void
    {
        $this->resetValidation('estadoRegistro');
        $nuevoEstado = DB::transaction(function () use ($id, $activoEsperado) {

            /* Obtener y bloquear el departamento */

            $departamento = Departamento::query()
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            $estadoAnterior = (bool) $departamento->activo;
            ConfirmarCambioEstado::verificar('catalogos.departamentos', $estadoAnterior, $activoEsperado);
            $nuevoEstado = ! $estadoAnterior;

            /* Actualizar estado */

            $departamento->update([
                'activo' => $nuevoEstado,
            ]);

            /* Registrar auditoría mediante el servicio */

            RegistrarAuditoria::cambioEstado(
                $departamento,
                $estadoAnterior,
                $nuevoEstado
            );

            return $nuevoEstado;
        }, 3);

        $this->notificarExito(
            'Estado actualizado',
            $nuevoEstado ? 'Departamento activado correctamente.' : 'Departamento desactivado correctamente.'
        );
    }

    public function render()
    {
        if ($this->mostrarModal) {
            Gate::authorize($this->departamentoId === null ? 'catalogos.departamentos.crear' : 'catalogos.departamentos.editar');
        }

        $departamentos = app(DepartamentosTable::class)->query([
            'buscar' => $this->buscar,
            'filtroEstado' => $this->filtroEstado,
            'sortColumn' => $this->sortColumn,
            'sortDirection' => $this->sortDirection,
        ])->paginate(10);

        return view(
            'livewire.catalogos.departamentos.index',
            compact('departamentos')
        );
    }
}
