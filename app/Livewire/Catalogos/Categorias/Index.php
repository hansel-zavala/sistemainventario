<?php

namespace App\Livewire\Catalogos\Categorias;

use App\Livewire\NotificaOperaciones;
use App\Models\Categoria;
use App\Services\Administracion\Auditorias\RegistrarAuditoria;
use App\Services\Catalogos\CategoriasTable;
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

    public const COLUMNS = CategoriasTable::COLUMNS;

    public array $visibleColumns = ['nombre', 'aplica_a', 'creado_por', 'activo'];

    public string $sortColumn = '';

    public string $sortDirection = '';

    public function boot(): void
    {
        Gate::authorize('catalogos.categorias.ver');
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
        $this->reset('buscar', 'filtroTipo', 'filtroEstado');
        $this->resetPage();
    }

    public function removeFilter(string $filter): void
    {
        abort_unless(in_array($filter, ['filtroTipo', 'filtroEstado'], true), 422);

        $this->reset($filter);
        $this->resetPage();
    }

    public string $buscar = '';

    public string $filtroTipo = '';

    public string $filtroEstado = '';

    #[Locked]
    public bool $mostrarModal = false;

    #[Locked]
    public ?int $categoriaId = null;

    public string $nombre = '';

    public string $aplicaA = 'equipo';

    public bool $activoCategoria = true;

    public function updatingBuscar(): void
    {
        $this->resetPage();
    }

    public function updatingFiltroTipo(): void
    {
        $this->resetPage();
    }

    public function updatingFiltroEstado(): void
    {
        $this->resetPage();
    }

    public function crearCategoria(): void
    {
        Gate::authorize('catalogos.categorias.crear');
        $this->resetFormulario();

        $this->mostrarModal = true;
    }

    public function editarCategoria(int $id): void
    {
        Gate::authorize('catalogos.categorias.editar');
        $categoria = Categoria::findOrFail($id);

        $this->categoriaId = $categoria->id;
        $this->nombre = $categoria->nombre;
        $this->aplicaA = $categoria->aplica_a;
        $this->activoCategoria = $categoria->activo;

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
        $this->categoriaId = null;
        $this->nombre = '';
        $this->aplicaA = 'equipo';
        $this->activoCategoria = true;
    }

    protected function rules(): array
    {
        return [
            'nombre' => [
                'required',
                'string',
                'max:100',
            ],

            'aplicaA' => [
                'required',
                'in:equipo,herramienta,insumo',
            ],

            'activoCategoria' => [
                'boolean',
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'nombre.required' => 'El nombre de la categoría es obligatorio.',

            'nombre.max' => 'El nombre no puede superar los 100 caracteres.',

            'aplicaA.required' => 'Debe seleccionar a qué tipo de inventario aplica la categoría.',

            'aplicaA.in' => 'El tipo seleccionado no es válido.',
        ];
    }

    public function guardarCategoria(): void
    {
        Gate::authorize($this->categoriaId === null ? 'catalogos.categorias.crear' : 'catalogos.categorias.editar');
        if ($this->categoriaId === null && ! $this->activoCategoria) {
            Gate::authorize('catalogos.categorias.desactivar');
        }
        $this->validarFormulario();

        $nombreNormalizado = trim($this->nombre);

        $esCreacion = $this->categoriaId === null;

        $guardado = DB::transaction(function () use (
            $nombreNormalizado,
            $esCreacion
        ) {

            /* Obtener la categoría actual para edición */

            $categoria = null;

            if (! $esCreacion) {
                $categoria = Categoria::query()
                    ->whereKey($this->categoriaId)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            /* Validar nombre duplicado para el mismo tipo */

            $duplicada = Categoria::query()
                ->where('aplica_a', $this->aplicaA)
                ->whereRaw(
                    'LOWER(TRIM(nombre)) = ?',
                    [mb_strtolower($nombreNormalizado)]
                )
                ->when(
                    ! $esCreacion,
                    fn ($query) => $query->where(
                        'id',
                        '!=',
                        $this->categoriaId
                    )
                )
                ->exists();

            if ($duplicada) {
                return false;
            }

            /* Preparar datos generales */

            $datos = [
                'nombre' => $nombreNormalizado,
                'aplica_a' => $this->aplicaA,
                'activo' => $this->activoCategoria,
            ];

            /* Registrar nueva categoría */

            if ($esCreacion) {

                $datos['creado_por'] = Auth::id();

                $categoria = Categoria::create($datos);
                RegistrarAuditoria::creacion($categoria, [
                    'nombre',
                    'aplica_a',
                    'activo',
                ]);
            } else {
                if ($categoria->aplica_a === 'equipo' && $this->aplicaA !== 'equipo') {
                    $categoria->tiposEquipo()->detach();
                }

                if ((bool) $categoria->activo !== (bool) $datos['activo']) {
                    Gate::authorize($datos['activo'] ? 'catalogos.categorias.activar' : 'catalogos.categorias.desactivar');
                }
                $categoria->fill($datos);
                RegistrarAuditoria::guardarActualizacion($categoria);
            }

            return true;
        }, 3);

        /* Validación y mensajes */

        if (! $guardado) {
            $this->addError(
                'nombre',
                'Ya existe una categoría con este nombre para el tipo seleccionado.'
            );

            return;
        }

        $this->notificarExito(
            $esCreacion ? 'Registro creado' : 'Cambios guardados',
            $esCreacion ? 'Categoría creada correctamente.' : 'Categoría actualizada correctamente.'
        );

        $this->cerrarModal();

        $this->resetPage();
    }

    public function cambiarEstado(int $id, bool $activoEsperado): void
    {
        $this->resetValidation('estadoRegistro');
        $nuevoEstado = DB::transaction(function () use ($id, $activoEsperado) {

            /* Obtener y bloquear la categoría. */
            $categoria = Categoria::query()
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            $estadoAnterior = (bool) $categoria->activo;
            ConfirmarCambioEstado::verificar('catalogos.categorias', $estadoAnterior, $activoEsperado);
            $nuevoEstado = ! $estadoAnterior;

            /* Actualizar el estado. */
            $categoria->update([
                'activo' => $nuevoEstado,
            ]);

            /* Registrar el cambio mediante el servicio. */
            RegistrarAuditoria::cambioEstado(
                $categoria,
                $estadoAnterior,
                $nuevoEstado
            );

            return $nuevoEstado;
        }, 3);

        $this->notificarExito(
            'Estado actualizado',
            $nuevoEstado ? 'Categoría activada correctamente.' : 'Categoría desactivada correctamente.'
        );
    }

    public function render()
    {
        if ($this->mostrarModal) {
            Gate::authorize($this->categoriaId === null ? 'catalogos.categorias.crear' : 'catalogos.categorias.editar');
        }

        $categorias = app(CategoriasTable::class)->query([
            'buscar' => $this->buscar,
            'filtroTipo' => $this->filtroTipo,
            'filtroEstado' => $this->filtroEstado,
            'sortColumn' => $this->sortColumn,
            'sortDirection' => $this->sortDirection,
        ])->paginate(10);

        return view(
            'livewire.catalogos.categorias.index',
            compact('categorias')
        );
    }
}
