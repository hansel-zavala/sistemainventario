<?php

namespace App\Livewire\Taller\Servicio;

use App\Models\IngresoTaller;
use App\Models\ServicioTaller;
use App\Services\ServiciosTallerTable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class Index extends Component
{
    use WithPagination;

    private const FILTERS = ['departamento', 'tecnico', 'desde', 'hasta'];

    public string $buscar = '';

    public string $buscarIngreso = '';

    public string $departamento = '';

    public string $tecnico = '';

    public string $desde = '';

    public string $hasta = '';

    /** @var list<string> */
    #[Locked]
    public array $visibleColumns = [];

    #[Locked]
    public string $sortColumn = '';

    #[Locked]
    public string $sortDirection = '';

    /** @var array<string, string|null> */
    public array $datos = [];

    #[Locked]
    public ?string $token = null;

    #[Locked]
    public ?IngresoTaller $ingreso = null;

    #[Locked]
    public ?ServicioTaller $servicioGuardado = null;

    public function boot(): void
    {
        Gate::authorize('acceder-taller');
    }

    public function mount(): void
    {
        $this->visibleColumns = array_keys(ServiciosTallerTable::COLUMNS);
        $ingresoId = request()->integer('ingreso');
        if ($ingresoId > 0) {
            $this->nuevaHoja();
            $this->seleccionarIngreso($ingresoId);
        }
    }

    public function updating(string $property): void
    {
        if ($property === 'buscar' || in_array($property, self::FILTERS, true)) {
            $this->resetPage();
        }
    }

    public function removeFilter(string $filter): void
    {
        abort_unless(in_array($filter, self::FILTERS, true), 422);

        $this->reset($filter);
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(self::FILTERS);
        $this->resetPage();
    }

    /** @param array<array-key, mixed> $columns */
    public function setVisibleColumns(array $columns): void
    {
        $validColumns = array_values(array_intersect(array_keys(ServiciosTallerTable::COLUMNS), array_filter($columns, 'is_string')));
        if ($validColumns !== []) {
            $this->visibleColumns = $validColumns;
        }
    }

    public function toggleColumn(string $column): void
    {
        abort_unless(isset(ServiciosTallerTable::COLUMNS[$column]), 422);

        $this->setVisibleColumns(in_array($column, $this->visibleColumns, true)
            ? array_diff($this->visibleColumns, [$column])
            : [...$this->visibleColumns, $column]);
    }

    public function sortBy(string $column): void
    {
        abort_unless(isset(ServiciosTallerTable::COLUMNS[$column]), 422);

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

    public function nuevaHoja(): void
    {
        $this->cerrarHoja();
        $this->servicioGuardado = null;
        $this->token = (string) Str::uuid();
        $this->datos['tecnico_asignado'] = Auth::user()->name;
    }

    public function cerrarHoja(): void
    {
        $this->reset('token', 'ingreso', 'buscarIngreso', 'datos');
        $this->resetValidation();
    }

    public function seleccionarIngreso(int $ingresoId): void
    {
        abort_if($this->token === null, 409);

        $ingreso = IngresoTaller::query()->whereNotNull('folio')->findOrFail($ingresoId);
        $this->ingreso = $ingreso;
        $this->buscarIngreso = '';
        $this->datos = array_replace($this->datos, [
            'departamento' => $ingreso->departamento_nombre,
            'usuario' => $ingreso->entregado_por,
            'tipo_aparato' => $ingreso->tipo_equipo,
            'marca' => $ingreso->marca,
            'modelo' => $ingreso->modelo,
            'numero_inventario' => $ingreso->numero_inventario,
            'numero_serie' => $ingreso->numero_serie,
            'descripcion_equipo' => implode(' · ', array_filter([$ingreso->color, $ingreso->condicion_equipo, $ingreso->estado_fisico])),
            'falla_reportada' => $ingreso->motivo,
            'tecnico_asignado' => $ingreso->tecnico_nombre,
        ]);
        $this->resetValidation();
    }

    public function quitarIngreso(): void
    {
        $this->ingreso = null;
    }

    public function guardar(): void
    {
        abort_if($this->token === null, 409);

        $datos = $this->validate([
            'datos.departamento' => ['required', 'string', 'max:255'],
            'datos.usuario' => ['required', 'string', 'max:255'],
            'datos.entrega_en' => ['required', 'date_format:Y-m-d\TH:i'],
            'datos.tipo_aparato' => ['nullable', 'string', 'max:100'],
            'datos.marca' => ['nullable', 'string', 'max:100'],
            'datos.modelo' => ['nullable', 'string', 'max:100'],
            'datos.numero_inventario' => ['nullable', 'string', 'max:100'],
            'datos.numero_serie' => ['nullable', 'string', 'max:100'],
            'datos.descripcion_equipo' => ['nullable', 'string', 'max:2000'],
            'datos.falla_reportada' => ['nullable', 'string', 'max:3000'],
            'datos.accesorios' => ['nullable', 'string', 'max:2000'],
            'datos.trabajo_realizado' => ['required', 'string', 'max:3000'],
            'datos.tecnico_asignado' => ['required', 'string', 'max:255'],
            'datos.recibido_por' => ['nullable', 'string', 'max:255'],
            'datos.recepcion_en' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ], [
            'required' => 'Completa este campo.',
            'date_format' => 'Indica una fecha y hora válidas.',
            'string' => 'Escribe un texto válido.',
            'max' => 'Usa hasta :max caracteres.',
        ])['datos'];

        $this->servicioGuardado = ServicioTaller::query()->createOrFirst(['token' => $this->token], [
            ...$datos,
            'ingreso_id' => $this->ingreso?->id,
            'registrado_por' => Auth::id(),
        ]);
        $this->cerrarHoja();
        $this->resetPage();
    }

    public function render(ServiciosTallerTable $table): View
    {
        $filters = $this->only(self::FILTERS);
        $filterErrors = Validator::make($filters, ServiciosTallerTable::filterRules($filters), ServiciosTallerTable::FILTER_MESSAGES)->errors();
        $query = $table->query($filterErrors->isEmpty() ? [
            ...$filters, 'buscar' => $this->buscar, 'sortColumn' => $this->sortColumn, 'sortDirection' => $this->sortDirection,
        ] : []);
        if ($filterErrors->isNotEmpty()) {
            $query->whereRaw('1 = 0');
        }
        $servicios = $query->with('ingreso:id,folio')->paginate(12);
        $opciones = [];
        foreach (['departamento' => 'departamento', 'tecnico' => 'tecnico_asignado'] as $filter => $column) {
            $opciones[$filter] = ServicioTaller::query()->distinct()->orderBy($column)->pluck($column, $column)->all();
        }

        $folio = trim($this->buscarIngreso);
        $resultados = $this->token !== null && $this->ingreso === null && $folio !== ''
            ? IngresoTaller::query()->whereNotNull('folio')->whereLike('folio', '%'.mb_substr($folio, 0, 30).'%')
                ->latest('id')->limit(8)->get(['id', 'folio', 'departamento_nombre', 'tipo_equipo'])
            : collect();

        return view('livewire.taller.servicio.index', compact('servicios', 'resultados', 'filters', 'filterErrors', 'opciones'));
    }
}
