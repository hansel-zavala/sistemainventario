<?php

namespace App\Livewire\Catalogos\TiposEquipo;

use App\Livewire\NotificaOperaciones;
use App\Models\Categoria;
use App\Models\TipoEquipo;
use App\Services\Administracion\Auditorias\RegistrarAuditoria;
use App\Services\Catalogos\TiposEquipoTable;
use App\Services\Compartido\ConfirmarCambioEstado;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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

    public const COLUMNS = TiposEquipoTable::COLUMNS;

    public array $visibleColumns = ['nombre', 'creado_por', 'activo'];

    public string $sortColumn = '';

    public string $sortDirection = '';

    public function boot(): void
    {
        Gate::authorize('catalogos.tipos-equipo.ver');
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
    public ?int $tipoEquipoId = null;

    public string $nombre = '';

    /** @var list<string|int> */
    public array $categoriaIds = [];

    public bool $activoTipoEquipo = true;

    public function updatingBuscar(): void
    {
        $this->resetPage();
    }

    public function updatingFiltroEstado(): void
    {
        $this->resetPage();
    }

    public function crearTipoEquipo(): void
    {
        Gate::authorize('catalogos.tipos-equipo.crear');
        $this->resetFormulario();

        $this->mostrarModal = true;
    }

    public function editarTipoEquipo(int $id): void
    {
        Gate::authorize('catalogos.tipos-equipo.editar');
        $tipoEquipo = TipoEquipo::findOrFail($id);

        $this->tipoEquipoId = $tipoEquipo->id;
        $this->nombre = $tipoEquipo->nombre;
        $this->categoriaIds = $tipoEquipo->categorias()->orderBy('categorias.id')
            ->pluck('categorias.id')->map(strval(...))->all();
        $this->activoTipoEquipo = $tipoEquipo->activo;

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
        $this->tipoEquipoId = null;
        $this->nombre = '';
        $this->categoriaIds = [];
        $this->activoTipoEquipo = true;
    }

    protected function rules(): array
    {
        return [
            'categoriaIds' => ['array', 'list'],
            'categoriaIds.*' => ['required', 'integer', 'min:1', 'distinct'],

            'nombre' => [
                'required',
                'string',
                'max:100',
            ],

            'activoTipoEquipo' => [
                'boolean',
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'categoriaIds.*' => 'Seleccione categorías válidas y sin duplicados.',

            'nombre.required' => 'El nombre del tipo de equipo es obligatorio.',

            'nombre.max' => 'El nombre no puede superar los 100 caracteres.',
        ];
    }

    public function guardarTipoEquipo(): void
    {
        Gate::authorize($this->tipoEquipoId === null ? 'catalogos.tipos-equipo.crear' : 'catalogos.tipos-equipo.editar');
        if ($this->tipoEquipoId === null && ! $this->activoTipoEquipo) {
            Gate::authorize('catalogos.tipos-equipo.desactivar');
        }
        $this->validarFormulario();

        $nombreNormalizado = trim($this->nombre);

        $esCreacion = $this->tipoEquipoId === null;

        $guardado = DB::transaction(function () use (
            $nombreNormalizado,
            $esCreacion
        ) {

            /* Obtener y bloquear el registro durante la edición */

            $tipoEquipo = null;

            if (! $esCreacion) {
                $tipoEquipo = TipoEquipo::query()
                    ->whereKey($this->tipoEquipoId)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            /* Validar nombres duplicados */

            $duplicado = TipoEquipo::query()
                ->whereRaw(
                    'LOWER(TRIM(nombre)) = ?',
                    [mb_strtolower($nombreNormalizado)]
                )
                ->when(
                    ! $esCreacion,
                    fn ($query) => $query->where(
                        'id',
                        '!=',
                        $this->tipoEquipoId
                    )
                )
                ->exists();

            if ($duplicado) {
                return false;
            }

            /* Preparar los datos */

            $datos = [
                'nombre' => $nombreNormalizado,
                'activo' => $this->activoTipoEquipo,
            ];

            /* Crear tipo de equipo */

            if ($esCreacion) {
                $datos['creado_por'] = Auth::id();
                $tipoEquipo = TipoEquipo::create($datos);
                RegistrarAuditoria::creacion($tipoEquipo, [
                    'nombre',
                    'activo',
                ]);
            } else {
                if ((bool) $tipoEquipo->activo !== (bool) $datos['activo']) {
                    Gate::authorize($datos['activo'] ? 'catalogos.tipos-equipo.activar' : 'catalogos.tipos-equipo.desactivar');
                }
                $tipoEquipo->fill($datos);
                RegistrarAuditoria::guardarActualizacion($tipoEquipo);
            }

            $categorias = Categoria::query()
                ->whereKey($this->categoriaIds)
                ->where('aplica_a', 'equipo')
                ->orderBy('id')
                ->sharedLock()
                ->pluck('id');

            if ($categorias->count() !== count($this->categoriaIds)) {
                throw ValidationException::withMessages([
                    'categoriaIds' => 'Seleccione solo categorías de Equipos.',
                ]);
            }

            if ($tipoEquipo->categorias()->pluck('categorias.id')->sort()->values()->all() !== $categorias->sort()->values()->all()) {
                Gate::authorize('catalogos.tipos-equipo.vincular-categoria');
                $tipoEquipo->categorias()->sync($categorias->all());
            }

            return true;
        }, 3);

        /* Mostrar error cuando exista un duplicado */

        if (! $guardado) {
            $this->addError(
                'nombre',
                'Ya existe un tipo de equipo con este nombre.'
            );

            return;
        }

        $this->notificarExito(
            $esCreacion ? 'Registro creado' : 'Cambios guardados',
            $esCreacion ? 'Tipo de equipo creado correctamente.' : 'Tipo de equipo actualizado correctamente.'
        );

        $this->cerrarModal();

        $this->resetPage();
    }

    public function cambiarEstado(int $id, bool $activoEsperado): void
    {
        $this->resetValidation('estadoRegistro');
        $nuevoEstado = DB::transaction(function () use ($id, $activoEsperado) {

            /* Obtener y bloquear el registro. */

            $tipoEquipo = TipoEquipo::query()
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            $estadoAnterior = (bool) $tipoEquipo->activo;
            ConfirmarCambioEstado::verificar('catalogos.tipos-equipo', $estadoAnterior, $activoEsperado);
            $nuevoEstado = ! $estadoAnterior;

            /* Actualizar estado. */

            $tipoEquipo->update([
                'activo' => $nuevoEstado,
            ]);

            /* Registrar auditoría mediante el servicio. */

            RegistrarAuditoria::cambioEstado(
                $tipoEquipo,
                $estadoAnterior,
                $nuevoEstado
            );

            return $nuevoEstado;
        }, 3);

        $this->notificarExito(
            'Estado actualizado',
            $nuevoEstado ? 'Tipo de equipo activado correctamente.' : 'Tipo de equipo desactivado correctamente.'
        );
    }

    public function render()
    {
        if ($this->mostrarModal) {
            Gate::authorize($this->tipoEquipoId === null ? 'catalogos.tipos-equipo.crear' : 'catalogos.tipos-equipo.editar');
        }

        $tiposEquipo = app(TiposEquipoTable::class)->query([
            'buscar' => $this->buscar,
            'filtroEstado' => $this->filtroEstado,
            'sortColumn' => $this->sortColumn,
            'sortDirection' => $this->sortDirection,
        ])->paginate(10);

        return view(
            'livewire.catalogos.tipos-equipo.index',
            [
                'tiposEquipo' => $tiposEquipo,
                'categorias' => $this->mostrarModal
                    ? Categoria::query()->where('aplica_a', 'equipo')->orderBy('aplica_a')->orderBy('nombre')->get()
                    : collect(),
            ]
        );
    }
}
