<?php

namespace App\Livewire\Catalogos\UnidadesMedida;

use App\Livewire\NotificaOperaciones;
use App\Models\UnidadMedida;
use App\Services\Administracion\Auditorias\RegistrarAuditoria;
use App\Services\Catalogos\UnidadesMedidaTable;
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

    public const COLUMNS = UnidadesMedidaTable::COLUMNS;

    public array $visibleColumns = ['nombre_singular', 'nombre_plural', 'abreviatura', 'permite_decimales', 'activo'];

    public string $sortColumn = '';

    public string $sortDirection = '';

    public function boot(): void
    {
        Gate::authorize('catalogos.unidades-medida.ver');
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
    public ?int $unidadMedidaId = null;

    public string $nombreSingular = '';

    public string $nombrePlural = '';

    public string $abreviatura = '';

    public bool $permiteDecimales = false;

    public bool $activoUnidad = true;

    public function updatingBuscar(): void
    {
        $this->resetPage();
    }

    public function updatingFiltroEstado(): void
    {
        $this->resetPage();
    }

    public function crearUnidadMedida(): void
    {
        Gate::authorize('catalogos.unidades-medida.crear');
        $this->resetFormulario();

        $this->mostrarModal = true;
    }

    public function editarUnidadMedida(int $id): void
    {
        Gate::authorize('catalogos.unidades-medida.editar');
        $unidad = UnidadMedida::findOrFail($id);

        $this->unidadMedidaId = $unidad->id;
        $this->nombreSingular = $unidad->nombre_singular;
        $this->nombrePlural = $unidad->nombre_plural;
        $this->abreviatura = $unidad->abreviatura ?? '';
        $this->permiteDecimales = $unidad->permite_decimales;
        $this->activoUnidad = $unidad->activo;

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
        $this->unidadMedidaId = null;
        $this->nombreSingular = '';
        $this->nombrePlural = '';
        $this->abreviatura = '';
        $this->permiteDecimales = false;
        $this->activoUnidad = true;
    }

    protected function rules(): array
    {
        return [
            'nombreSingular' => [
                'required',
                'string',
                'max:50',
            ],

            'nombrePlural' => [
                'required',
                'string',
                'max:50',
            ],

            'abreviatura' => [
                'nullable',
                'string',
                'max:15',
            ],

            'permiteDecimales' => [
                'boolean',
            ],

            'activoUnidad' => [
                'boolean',
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'nombreSingular.required' => 'El nombre en singular es obligatorio.',

            'nombreSingular.max' => 'El nombre en singular no puede superar los 50 caracteres.',

            'nombrePlural.required' => 'El nombre en plural es obligatorio.',

            'nombrePlural.max' => 'El nombre en plural no puede superar los 50 caracteres.',

            'abreviatura.max' => 'La abreviatura no puede superar los 15 caracteres.',
        ];
    }

    public function guardarUnidadMedida(): void
    {
        Gate::authorize($this->unidadMedidaId === null ? 'catalogos.unidades-medida.crear' : 'catalogos.unidades-medida.editar');
        if ($this->unidadMedidaId === null && ! $this->activoUnidad) {
            Gate::authorize('catalogos.unidades-medida.desactivar');
        }
        $this->validarFormulario();

        $singular = trim($this->nombreSingular);
        $plural = trim($this->nombrePlural);
        $abreviatura = trim($this->abreviatura);

        $esCreacion = $this->unidadMedidaId === null;

        $resultado = DB::transaction(function () use (
            $singular,
            $plural,
            $abreviatura,
            $esCreacion
        ) {

            $unidad = null;

            /* Bloquear el registro en caso de edición. */
            if (! $esCreacion) {
                $unidad = UnidadMedida::query()
                    ->whereKey($this->unidadMedidaId)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            /* Validar nombre singular duplicado. */
            $duplicadoSingular = UnidadMedida::query()
                ->whereRaw(
                    'LOWER(TRIM(nombre_singular)) = ?',
                    [mb_strtolower($singular)]
                )
                ->when(
                    ! $esCreacion,
                    fn ($query) => $query->where(
                        'id',
                        '!=',
                        $this->unidadMedidaId
                    )
                )
                ->exists();

            if ($duplicadoSingular) {
                return 'singular';
            }

            /* Validar nombre plural duplicado. */
            $duplicadoPlural = UnidadMedida::query()
                ->whereRaw(
                    'LOWER(TRIM(nombre_plural)) = ?',
                    [mb_strtolower($plural)]
                )
                ->when(
                    ! $esCreacion,
                    fn ($query) => $query->where(
                        'id',
                        '!=',
                        $this->unidadMedidaId
                    )
                )
                ->exists();

            if ($duplicadoPlural) {
                return 'plural';
            }

            /* Datos generales de la unidad. */
            $datos = [
                'nombre_singular' => $singular,
                'nombre_plural' => $plural,

                'abreviatura' => $abreviatura !== ''
                    ? $abreviatura
                    : null,

                'permite_decimales' => $this->permiteDecimales,
                'activo' => $this->activoUnidad,
            ];

            /* Creación de una unidad. */

            if ($esCreacion) {

                $datos['creado_por'] = Auth::id();

                $unidad = UnidadMedida::create($datos);

                RegistrarAuditoria::creacion($unidad, [
                    'nombre_singular',
                    'nombre_plural',
                    'abreviatura',
                    'permite_decimales',
                    'activo',
                ]);
            } else {
                if ((bool) $unidad->activo !== (bool) $datos['activo']) {
                    Gate::authorize($datos['activo'] ? 'catalogos.unidades-medida.activar' : 'catalogos.unidades-medida.desactivar');
                }
                $unidad->fill($datos);
                RegistrarAuditoria::guardarActualizacion($unidad);
            }

            return 'ok';
        }, 3);

        /* Mostrar errores de duplicados. */
        if ($resultado === 'singular') {
            $this->addError(
                'nombreSingular',
                'Ya existe una unidad de medida con este nombre en singular.'
            );

            return;
        }

        if ($resultado === 'plural') {
            $this->addError(
                'nombrePlural',
                'Ya existe una unidad de medida con este nombre en plural.'
            );

            return;
        }

        $this->notificarExito(
            $esCreacion ? 'Registro creado' : 'Cambios guardados',
            $esCreacion ? 'Unidad de medida creada correctamente.' : 'Unidad de medida actualizada correctamente.'
        );

        $this->cerrarModal();
        $this->resetPage();
    }

    public function cambiarEstado(int $id, bool $activoEsperado): void
    {
        $this->resetValidation('estadoRegistro');
        $nuevoEstado = DB::transaction(function () use ($id, $activoEsperado) {

            /* Obtener y bloquear la unidad. */
            $unidad = UnidadMedida::query()
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            $estadoAnterior = (bool) $unidad->activo;
            ConfirmarCambioEstado::verificar('catalogos.unidades-medida', $estadoAnterior, $activoEsperado);
            $nuevoEstado = ! $estadoAnterior;

            /* Actualizar el estado. */
            $unidad->update([
                'activo' => $nuevoEstado,
            ]);

            /* Registrar mediante el servicio compartido. */
            RegistrarAuditoria::cambioEstado(
                $unidad,
                $estadoAnterior,
                $nuevoEstado
            );

            return $nuevoEstado;
        }, 3);

        $this->notificarExito(
            'Estado actualizado',
            $nuevoEstado ? 'Unidad de medida activada correctamente.' : 'Unidad de medida desactivada correctamente.'
        );
    }

    public function render()
    {
        if ($this->mostrarModal) {
            Gate::authorize($this->unidadMedidaId === null ? 'catalogos.unidades-medida.crear' : 'catalogos.unidades-medida.editar');
        }

        $unidades = app(UnidadesMedidaTable::class)->query([
            'buscar' => $this->buscar,
            'filtroEstado' => $this->filtroEstado,
            'sortColumn' => $this->sortColumn,
            'sortDirection' => $this->sortDirection,
        ])->paginate(10);

        return view(
            'livewire.catalogos.unidades-medida.index',
            compact('unidades')
        );
    }
}
