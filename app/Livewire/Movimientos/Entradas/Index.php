<?php

namespace App\Livewire\Movimientos\Entradas;

use App\Livewire\NotificaOperaciones;
use App\Models\Herramienta;
use App\Models\Insumo;
use App\Models\Tinta;
use App\Services\Movimientos\Entradas\EntradasTable;
use App\Services\Movimientos\RegistrarMovimiento;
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

    public string $buscar = '';

    private const FILTERS = ['tipoArticulo', 'desde', 'hasta', 'orden'];

    public string $tipoArticulo = '';

    public string $desde = '';

    public string $hasta = '';

    public string $orden = EntradasTable::DEFAULT_ORDER;

    #[Locked]
    public bool $mostrarModal = false;

    public string $observaciones = '';

    public array $detalles = [];

    public function boot(): void
    {
        Gate::authorize('movimientos.entradas.ver');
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
            $this->nuevaEntrada();
        }
    }

    public function nuevaEntrada(): void
    {
        Gate::authorize('movimientos.entradas.registrar');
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
        $this->observaciones = '';
        $this->detalles = [];
    }

    public function agregarDetalle(): void
    {
        Gate::authorize('movimientos.entradas.registrar');
        $this->detalles[] = [
            'tipo_item' => '',
            'item_id' => '',
            'cantidad' => '',
        ];
    }

    public function eliminarDetalle(int $indice): void
    {
        Gate::authorize('movimientos.entradas.registrar');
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
        Gate::authorize('movimientos.entradas.registrar');
        /*
        | Cuando cambia el tipo de artículo,
        | limpiamos el artículo seleccionado.
        */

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
        ];
    }

    public function guardarEntrada(): void
    {
        Gate::authorize('movimientos.entradas.registrar');
        $datos = $this->validarFormulario();

        app(RegistrarMovimiento::class)->registrar([
            'tipo' => 'entrada',
            'observaciones' => trim($this->observaciones) !== '' ? trim($this->observaciones) : null,
            'registrado_por' => Auth::id(),
        ], $datos['detalles']);

        $this->notificarExito('Entrada registrada', 'Entrada de inventario registrada correctamente.');

        $this->cerrarModal();

        $this->resetPage();
    }

    public function render(EntradasTable $table): View
    {
        if ($this->mostrarModal) {
            Gate::authorize('movimientos.entradas.registrar');
        }

        $filters = [
            'tipoArticulo' => $this->tipoArticulo,
            'desde' => $this->desde,
            'hasta' => $this->hasta,
            'orden' => $this->orden,
        ];
        $filterErrors = Validator::make($filters, EntradasTable::filterRules($filters), EntradasTable::FILTER_MESSAGES)->errors();
        $movimientos = $table->query($filterErrors->isEmpty() ? [...$filters, 'buscar' => $this->buscar] : [])
            ->when($filterErrors->isNotEmpty(), fn ($query) => $query->whereRaw('1 = 0'))
            ->paginate(10);

        $herramientas = Herramienta::query()
            ->where('activo', true)
            ->where(
                'tipo_control',
                'cantidad'
            )
            ->with('unidadMedida')
            ->orderBy('nombre')
            ->get();

        $insumos = Insumo::query()
            ->where('activo', true)
            ->with('unidadMedida')
            ->orderBy('nombre')
            ->get();

        $tintas = Tinta::query()
            ->where('activo', true)
            ->with('marca')
            ->orderBy('nombre')
            ->orderBy('color')
            ->get();

        return view(
            'livewire.movimientos.entradas.index',
            compact(
                'movimientos',
                'filters',
                'filterErrors',
                'herramientas',
                'insumos',
                'tintas'
            )
        );
    }
}
