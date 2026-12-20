<?php

namespace App\Livewire\Taller\Ingresos;

use App\Models\Departamento;
use App\Models\IngresoTaller;
use App\Services\Taller\Ingresos\IngresosTallerTable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class Index extends Component
{
    use WithPagination;

    private const FILTERS = ['tipoEquipo', 'departamentoId', 'filtroEstado', 'desde', 'hasta'];

    #[Url(as: 'q')]
    public string $buscar = '';

    public string $tipoEquipo = '';

    public string $departamentoId = '';

    #[Url]
    public string $filtroEstado = '';

    #[Url]
    public string $estadoAtencion = '';

    #[Url]
    public string $etapaAtencion = '';

    public string $desde = '';

    public string $hasta = '';

    /** @var list<string> */
    #[Locked]
    public array $visibleColumns = [];

    #[Locked]
    public string $sortColumn = '';

    #[Locked]
    public string $sortDirection = '';

    #[Locked]
    public bool $mostrarNuevoIngreso = false;

    #[Locked]
    public ?int $borradorGuardadoId = null;

    #[Locked]
    public ?IngresoTaller $ingresoDetalle = null;

    #[Locked]
    public bool $editandoIngreso = false;

    #[Locked]
    public bool $enAtencion = false;

    public function boot(): void
    {
        Gate::authorize('taller.ingresos.ver');
        Gate::authorize('acceder-taller');
    }

    public function mount(): void
    {
        $this->visibleColumns = array_keys(IngresosTallerTable::COLUMNS);
        $this->enAtencion = request()->routeIs('taller.atencion.index');
        if ($this->enAtencion) {
            return;
        }

        $ingresoId = request()->integer('ingreso', request()->integer('borrador'));
        if ($ingresoId > 0) {
            $this->verIngreso($ingresoId);
        }
    }

    public function abrirNuevoIngreso(): void
    {
        Gate::authorize('taller.ingresos.crear');
        $this->borradorGuardadoId = null;
        $this->ingresoDetalle = null;
        $this->mostrarNuevoIngreso = true;
    }

    public function cerrarNuevoIngreso(): void
    {
        $this->mostrarNuevoIngreso = false;
        $this->dispatch('taller-ingreso-modal-cerrado');
    }

    #[On('taller-borrador-guardado')]
    public function confirmarBorradorGuardado(int $ingresoId): void
    {
        $this->borradorGuardadoId = $ingresoId;
        if ($this->ingresoDetalle?->id === $ingresoId) {
            $this->cerrarDetalleIngreso();

            return;
        }

        $this->cerrarNuevoIngreso();
    }

    public function verIngreso(int $ingresoId): void
    {
        Gate::authorize('taller.ingresos.detalle');
        $this->abrirIngreso(IngresoTaller::query()->findOrFail($ingresoId), false);
    }

    public function editarIngreso(int $ingresoId): void
    {
        Gate::authorize('taller.ingresos.editar');
        Gate::authorize('taller.ingresos.detalle');
        $ingreso = IngresoTaller::query()->findOrFail($ingresoId);
        abort_if($ingreso->firmado(), 409);

        $this->abrirIngreso($ingreso, true);
    }

    private function abrirIngreso(IngresoTaller $ingreso, bool $editar): void
    {
        $this->ingresoDetalle = $ingreso;
        $this->editandoIngreso = $editar;
        $this->borradorGuardadoId = null;
        $this->mostrarNuevoIngreso = false;
    }

    #[On('taller-borrador-emitido')]
    #[On('taller-ingreso-editado')]
    public function actualizarBorradorEmitido(int $ingresoId): void
    {
        if ($this->ingresoDetalle?->id === $ingresoId) {
            $this->ingresoDetalle->refresh();
        }
    }

    public function cerrarDetalleIngreso(): void
    {
        $ingresoId = $this->ingresoDetalle?->id;
        $this->ingresoDetalle = null;
        $this->dispatch('taller-ingreso-modal-cerrado', ingresoId: $ingresoId, desdeEdicion: $this->editandoIngreso);
        $this->editandoIngreso = false;
    }

    public function updating(string $property): void
    {
        if ($property === 'buscar' || in_array($property, $this->camposFiltro(), true)) {
            $this->resetPage();
        }
    }

    public function removeFilter(string $filter): void
    {
        abort_unless(in_array($filter, $this->camposFiltro(), true), 422);

        $this->reset($filter);
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset($this->camposFiltro());
        $this->resetPage();
    }

    /** @return list<string> */
    private function camposFiltro(): array
    {
        return $this->enAtencion ? [...self::FILTERS, 'estadoAtencion', 'etapaAtencion'] : self::FILTERS;
    }

    /** @param array<array-key, mixed> $columns */
    public function setVisibleColumns(array $columns): void
    {
        $validColumns = array_values(array_intersect(array_keys(IngresosTallerTable::COLUMNS), array_filter($columns, 'is_string')));
        if ($validColumns !== []) {
            $this->visibleColumns = $validColumns;
        }
    }

    public function toggleColumn(string $column): void
    {
        abort_unless(isset(IngresosTallerTable::COLUMNS[$column]), 422);

        $this->setVisibleColumns(in_array($column, $this->visibleColumns, true)
            ? array_diff($this->visibleColumns, [$column])
            : [...$this->visibleColumns, $column]);
    }

    public function sortBy(string $column): void
    {
        abort_unless(isset(IngresosTallerTable::COLUMNS[$column]), 422);

        if ($this->sortColumn !== $column) {
            $this->sortColumn = $column;
            $this->sortDirection = 'asc';
        } elseif ($this->sortDirection === 'asc') {
            $this->sortDirection = 'desc';
        } else {
            $this->reset('sortColumn', 'sortDirection');
        }

        $this->resetPage();
    }

    public function render(IngresosTallerTable $table): View
    {
        if ($this->ingresoDetalle) {
            Gate::authorize('taller.ingresos.detalle');
        }
        $filters = $this->only($this->camposFiltro());
        $filterErrors = Validator::make($filters, IngresosTallerTable::filterRules($filters, $this->enAtencion), IngresosTallerTable::FILTER_MESSAGES)->errors();
        $query = $table->query($filterErrors->isEmpty() ? [
            ...$filters,
            'buscar' => $this->buscar,
            'sortColumn' => $this->sortColumn,
            'sortDirection' => $this->sortDirection,
        ] : [], $this->enAtencion);
        if ($filterErrors->isNotEmpty()) {
            $query->whereRaw('1 = 0');
        }
        $ingresos = $query->paginate(12);
        $equipmentTypes = IngresoTaller::query()->whereNotNull('tipo_equipo')->where('tipo_equipo', '<>', '')
            ->distinct()->orderBy('tipo_equipo')->pluck('tipo_equipo');
        $typeOptions = $equipmentTypes->mapWithKeys(fn (string $type): array => [$type => $type])->all();
        $departmentOptions = Departamento::query()->orderBy('nombre')->orderBy('id')->pluck('nombre', 'id')->all();

        return view('livewire.taller.ingresos.index', compact('ingresos', 'filters', 'filterErrors', 'typeOptions', 'departmentOptions'));
    }
}
