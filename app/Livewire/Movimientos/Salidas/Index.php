<?php

namespace App\Livewire\Movimientos\Salidas;

use App\Livewire\NotificaOperaciones;
use App\Models\Departamento;
use App\Models\Herramienta;
use App\Models\Insumo;
use App\Models\PrestamoDetalle;
use App\Models\Tinta;
use App\Services\Movimientos\RegistrarMovimiento;
use App\Services\Movimientos\Salidas\SalidasTable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class Index extends Component
{
    use NotificaOperaciones;
    use WithPagination;

    private const FILTERS = ['tipoArticulo', 'desde', 'hasta', 'destino', 'orden'];

    public string $buscar = '';

    public string $tipoArticulo = '';

    public string $desde = '';

    public string $hasta = '';

    public string $orden = SalidasTable::DEFAULT_ORDER;

    public string $destino = '';

    #[Locked]
    public bool $mostrarModal = false;

    public string $observaciones = '';

    public string $departamentoDestinoId = '';

    public string $personaRecibe = '';

    public string $motivo = '';

    public array $detalles = [];

    public function boot(): void
    {
        Gate::authorize('movimientos.salidas.ver');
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

    public function mount(): void
    {
        if (request()->query('accion') === 'crear') {
            $this->nuevaSalida();
        }
    }

    public function nuevaSalida(): void
    {
        Gate::authorize('movimientos.salidas.registrar');
        $this->resetFormulario();

        $this->agregarDetalle();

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
        $this->departamentoDestinoId = '';
        $this->personaRecibe = '';
        $this->motivo = '';
        $this->observaciones = '';
        $this->detalles = [];
    }

    public function agregarDetalle(): void
    {
        Gate::authorize('movimientos.salidas.registrar');
        $this->detalles[] = [
            'tipo_item' => '',
            'item_id' => '',
            'cantidad' => '',
        ];
    }

    public function eliminarDetalle(int $indice): void
    {
        Gate::authorize('movimientos.salidas.registrar');
        if (count($this->detalles) <= 1) {
            return;
        }

        unset($this->detalles[$indice]);

        $this->detalles = array_values(
            $this->detalles
        );

        $this->resetValidation();
    }

    public function updatedDetalles(
        $value,
        string $key
    ): void {
        Gate::authorize('movimientos.salidas.registrar');

        if (
            str_ends_with(
                $key,
                '.tipo_item'
            )
        ) {
            $partes = explode('.', $key);

            $indice = (int) $partes[0];

            if (isset($this->detalles[$indice])) {
                $this->detalles[$indice]['item_id'] = '';
            }
        }
    }

    protected function rules(): array
    {
        return [
            'departamentoDestinoId' => [
                'required',
                'integer',
                'exists:departamentos,id',
            ],

            'personaRecibe' => [
                'required',
                'string',
                'max:150',
            ],

            'motivo' => [
                'required',
                'string',
                'max:255',
            ],

            'observaciones' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'detalles' => [
                'required',
                'array',
                'min:1',
            ],

            'detalles.*.tipo_item' => [
                'required',
                'in:herramienta,insumo,tinta',
            ],

            'detalles.*.item_id' => [
                'required',
                'integer',
            ],

            'detalles.*.cantidad' => [
                'required',
                'numeric',
                'gt:0',
                'max:9999999999.99',
                'decimal:0,2',
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'observaciones.max' => 'Las observaciones no pueden superar los 2000 caracteres.',

            'detalles.*.tipo_item.required' => 'Debe seleccionar el tipo de artículo.',

            'detalles.*.tipo_item.in' => 'El tipo de artículo seleccionado no es válido.',

            'detalles.*.item_id.required' => 'Debe seleccionar un artículo.',

            'detalles.*.item_id.integer' => 'El artículo seleccionado no es válido.',

            'detalles.*.cantidad.required' => 'Debe ingresar la cantidad.',

            'detalles.*.cantidad.numeric' => 'La cantidad debe ser numérica.',

            'detalles.*.cantidad.max' => 'La cantidad supera el máximo permitido.',
            'detalles.*.cantidad.gt' => 'La cantidad debe ser mayor que cero.',
            'detalles.*.cantidad.decimal' => 'La cantidad admite hasta dos decimales.',

            'departamentoDestinoId.required' => 'Debe seleccionar el departamento destino.',

            'departamentoDestinoId.exists' => 'El departamento seleccionado no es válido.',

            'personaRecibe.required' => 'Debe indicar quién recibe los artículos.',

            'personaRecibe.max' => 'El nombre de la persona no puede superar los 150 caracteres.',

            'motivo.required' => 'Debe indicar el motivo de la salida.',

            'motivo.max' => 'El motivo no puede superar los 255 caracteres.',
        ];
    }

    public function guardarSalida(): void
    {
        Gate::authorize('movimientos.salidas.registrar');
        $datos = $this->validarFormulario();

        app(RegistrarMovimiento::class)->registrar([
            'tipo' => 'salida',
            'departamento_destino_id' => (int) $this->departamentoDestinoId,
            'persona_recibe' => trim($this->personaRecibe),
            'motivo' => trim($this->motivo),
            'observaciones' => trim($this->observaciones) !== '' ? trim($this->observaciones) : null,
            'registrado_por' => Auth::id(),
        ], $datos['detalles']);

        $this->notificarExito('Salida registrada', 'Salida de inventario registrada correctamente.');

        $this->cerrarModal();

        $this->resetPage();
    }

    public function render(SalidasTable $table): View
    {
        if ($this->mostrarModal) {
            Gate::authorize('movimientos.salidas.registrar');
        }

        $filters = [
            'tipoArticulo' => $this->tipoArticulo,
            'desde' => $this->desde,
            'hasta' => $this->hasta,
            'orden' => $this->orden,
            'destino' => $this->destino,
        ];
        $filterErrors = Validator::make($filters, SalidasTable::filterRules($filters), SalidasTable::FILTER_MESSAGES)->errors();
        $movimientos = $table->query($filterErrors->isEmpty() ? [...$filters, 'buscar' => $this->buscar] : [])
            ->when($filterErrors->isNotEmpty(), fn ($query) => $query->whereRaw('1 = 0'))
            ->paginate(10);

        /*
        |--------------------------------------------------------------------------
        | Herramientas por cantidad
        |--------------------------------------------------------------------------
        */

        $herramientas = Herramienta::query()
            ->where('activo', true)

            ->where(
                'tipo_control',
                'cantidad'
            )

            ->where(
                'cantidad_actual',
                '>',
                0
            )

            ->with('unidadMedida')

            ->orderBy('nombre')

            ->get();

        /*
        |--------------------------------------------------------------------------
        | Insumos con existencia
        |--------------------------------------------------------------------------
        */

        $insumos = Insumo::query()
            ->where('activo', true)

            ->where(
                'cantidad_actual',
                '>',
                0
            )

            ->with('unidadMedida')

            ->orderBy('nombre')

            ->get();

        /*
        |--------------------------------------------------------------------------
        | Tinta con botellas completas
        |--------------------------------------------------------------------------
        */

        $tintas = Tinta::query()
            ->where('activo', true)

            ->where(
                'botellas_completas',
                '>',
                0
            )

            ->with('marca')

            ->orderBy('nombre')
            ->orderBy('color')

            ->get();

        $destinationDepartments = Departamento::query()->orderBy('nombre')->orderBy('id')->get(['id', 'nombre', 'sigla', 'activo']);
        $departamentos = $destinationDepartments->where('activo', true);
        $destinationOptions = [SalidasTable::NO_DESTINATION => SalidasTable::destinationName(null)]
            + $destinationDepartments->mapWithKeys(fn (Departamento $department): array => [
                $department->id => SalidasTable::destinationName($department),
            ])->all();

        // Cantidades pendientes de devolución por herramienta.
        $pendientesHerramientas = PrestamoDetalle::query()
            ->where('estado', 'prestado')
            ->whereNotNull('herramienta_id')
            ->select('herramienta_id')
            ->selectRaw(
                'SUM(cantidad_prestada - cantidad_devuelta) AS pendiente'
            )
            ->groupBy('herramienta_id')
            ->pluck('pendiente', 'herramienta_id');

        // Disponibilidad real de cada herramienta.
        $disponiblesHerramientas = [];

        foreach ($herramientas as $herramienta) {

            $pendiente = (float) (
                $pendientesHerramientas[$herramienta->id] ?? 0
            );

            $disponiblesHerramientas[$herramienta->id] = max(
                0,
                round(
                    (float) $herramienta->cantidad_actual - $pendiente,
                    2
                )
            );
        }

        // Ocultar las herramientas sin unidades disponibles.
        $herramientas = $herramientas
            ->filter(
                fn ($herramienta) => $disponiblesHerramientas[$herramienta->id] > 0
            );

        return view(
            'livewire.movimientos.salidas.index',
            compact(
                'movimientos',
                'filters',
                'filterErrors',
                'destinationOptions',
                'herramientas',
                'insumos',
                'tintas',
                'departamentos',
                'disponiblesHerramientas'
            )
        );
    }
}
