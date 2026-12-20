<?php

namespace App\Livewire\Movimientos\Devoluciones;

use App\Livewire\NotificaOperaciones;
use App\Models\Departamento;
use App\Models\Prestamo;
use App\Models\PrestamoDetalle;
use App\Models\PrestamoDevolucion;
use App\Services\Inventario\CantidadInventario;
use App\Services\Movimientos\Devoluciones\DevolucionesTable;
use App\Services\Movimientos\MovimientosTable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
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

    private const FILTERS = ['filtroEstado', 'tipoArticulo', 'desde', 'hasta', 'destino', 'orden', 'tipoFecha'];

    public string $tipoArticulo = '';

    public string $desde = '';

    public string $hasta = '';

    public string $destino = '';

    public string $orden = MovimientosTable::DEFAULT_ORDER;

    public string $tipoFecha = DevolucionesTable::DEFAULT_DATE;

    public string $buscar = '';

    public string $filtroEstado = DevolucionesTable::DEFAULT_STATE;

    #[Locked]
    public bool $mostrarModal = false;

    #[Locked]
    public ?int $prestamoId = null;

    /** @var array<int, int> */
    #[Locked]
    public array $devueltoAlAbrir = [];

    public array $seleccionados = [];

    public array $cantidades = [];

    public array $observacionesDetalle = [];

    public function boot(): void
    {
        Gate::authorize('movimientos.devoluciones.ver');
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

    public function abrirDevolucion(int $id): void
    {
        Gate::authorize('movimientos.devoluciones.registrar');
        $prestamo = Prestamo::query()
            ->whereKey($id)
            ->where('estado', 'activo')
            ->whereHas('detalles', function ($query) {
                $query->where('estado', 'prestado');
            })
            ->with([
                'detalles' => fn ($query) => $query->where('estado', 'prestado'),
            ])
            ->firstOrFail();

        $this->prestamoId = $prestamo->id;
        $this->devueltoAlAbrir = [];
        $this->seleccionados = [];
        $this->cantidades = [];
        $this->observacionesDetalle = [];

        foreach ($prestamo->detalles as $detalle) {
            $this->devueltoAlAbrir[$detalle->id] = CantidadInventario::centesimas($detalle->cantidad_devuelta);
            $this->seleccionados[$detalle->id] = false;

            $this->cantidades[$detalle->id] =
                $detalle->cantidad_pendiente == 1
                    ? '1'
                    : '';
        }

        $this->resetValidation();
        $this->mostrarModal = true;
    }

    public function cerrarModal(): void
    {
        $this->mostrarModal = false;
        $this->prestamoId = null;
        $this->devueltoAlAbrir = [];
        $this->seleccionados = [];
        $this->cantidades = [];
        $this->observacionesDetalle = [];

        $this->resetValidation();
    }

    protected function rules(): array
    {
        return [
            'seleccionados' => ['required', 'array'],
            'seleccionados.*' => ['boolean'],
            'cantidades' => ['array'],
            'cantidades.*' => ['nullable', 'numeric', 'gt:0', 'decimal:0,2'],
            'observacionesDetalle' => ['array'],
            'observacionesDetalle.*' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function messages(): array
    {
        return [
            'cantidades.*.numeric' => 'Ingrese una cantidad válida.',
            'cantidades.*.gt' => 'La cantidad debe ser mayor que cero.',
            'cantidades.*.decimal' => 'Solo se permiten hasta dos decimales.',
            'observacionesDetalle.*.max' => 'Las observaciones no pueden superar 1000 caracteres.',
        ];
    }

    public function guardarDevolucion(): void
    {
        Gate::authorize('movimientos.devoluciones.registrar');
        if ($this->prestamoId === null) {
            $this->validandoFormulario = true;
            $this->addError('seleccionados', 'Debe seleccionar un préstamo.');

            return;
        }

        /*
         * Validar únicamente las cantidades seleccionadas.
         * Los campos de los activos no seleccionados se ignoran.
         */
        $this->validarFormulario([
            'seleccionados' => ['required', 'array'],
            'seleccionados.*' => ['boolean'],
            'observacionesDetalle' => ['array'],
            'observacionesDetalle.*' => [
                'nullable', 'string', 'max:1000',
            ],
        ]);

        $ids = collect($this->seleccionados)
            ->filter(fn ($valor) => $valor === true)
            ->keys()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();

        if (count($ids) === 0) {
            $this->addError(
                'seleccionados',
                'Seleccione al menos un activo para devolver.'
            );

            return;
        }

        $cantidadesValidadas = [];

        foreach ($ids as $id) {
            $valor = $this->cantidades[$id] ?? null;

            $validador = validator(
                ['cantidad' => $valor],
                [
                    'cantidad' => [
                        'required',
                        'numeric',
                        'gt:0',
                        'max:9999999999.99',
                        'decimal:0,2',
                    ],
                ]
            );

            if ($validador->fails()) {
                $this->addError(
                    "cantidades.$id",
                    'Ingrese una cantidad positiva de hasta dos decimales.'
                );

                continue;
            }

            $cantidadesValidadas[$id] = CantidadInventario::centesimas($valor);
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $pendientes = DB::transaction(function () use (
            $ids,
            $cantidadesValidadas
        ): bool {
            /*
             * Un solo usuario procesa este préstamo
             * a la vez.
             */
            $prestamo = Prestamo::query()
                ->whereKey($this->prestamoId)
                ->lockForUpdate()
                ->first();

            if (! $prestamo || $prestamo->estado !== 'activo') {
                throw ValidationException::withMessages([
                    'seleccionados' => 'El préstamo ya no está activo.',
                ]);
            }

            $detalles = PrestamoDetalle::query()
                ->where('prestamo_id', $prestamo->id)
                ->whereIn('id', $ids)
                ->where('estado', 'prestado')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($detalles->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'seleccionados' => 'Uno de los activos ya fue devuelto o no pertenece a este préstamo.',
                ]);
            }

            $fecha = now();

            foreach ($detalles as $detalle) {
                $cantidad = $cantidadesValidadas[$detalle->id];
                $devuelto = CantidadInventario::centesimas($detalle->cantidad_devuelta);
                if (($this->devueltoAlAbrir[$detalle->id] ?? null) !== $devuelto) {
                    throw ValidationException::withMessages([
                        "cantidades.{$detalle->id}" => 'Ya se registró otra devolución. Vuelva a abrir el formulario para revisar el saldo.',
                    ]);
                }
                $prestado = CantidadInventario::centesimas($detalle->cantidad_prestada);
                $pendiente = $prestado - $devuelto;

                if ($cantidad > $pendiente) {
                    throw ValidationException::withMessages([
                        "cantidades.{$detalle->id}" => 'Solo quedan '.($pendiente / 100).' unidades pendientes.',
                    ]);
                }

                $esPorCantidad =
                    $detalle->herramienta_id !== null
                    && $detalle->herramienta?->tipo_control === 'cantidad';

                /*
                 * Equipos y herramientas individuales
                 * solo admiten devoluciones de 1 unidad.
                 */
                if (
                    ! $esPorCantidad
                    && $cantidad !== 100
                ) {
                    throw ValidationException::withMessages([
                        "cantidades.{$detalle->id}" => 'Este activo debe devolverse como una unidad.',
                    ]);
                }

                if ($esPorCantidad) {
                    $detalle->load('herramienta.unidadMedida');

                    $permiteDecimales =
                        (bool) $detalle->herramienta
                            ?->unidadMedida?->permite_decimales;

                    if (
                        ! $permiteDecimales
                        && $cantidad % 100 !== 0
                    ) {
                        throw ValidationException::withMessages([
                            "cantidades.{$detalle->id}" => 'La unidad de medida no permite decimales.',
                        ]);
                    }
                }

                $nuevaCantidadDevuelta = $devuelto + $cantidad;
                $completado = $nuevaCantidadDevuelta === $prestado;

                $observaciones = trim(
                    (string) (
                        $this->observacionesDetalle[$detalle->id]
                        ?? ''
                    )
                );

                /*
                 * Guardar el evento independiente.
                 */
                PrestamoDevolucion::create([
                    'prestamo_detalle_id' => $detalle->id,
                    'cantidad' => CantidadInventario::decimal($cantidad),
                    'fecha_devolucion' => $fecha,
                    'recibido_por' => Auth::id(),
                    'observaciones' => $observaciones !== ''
                            ? $observaciones
                            : null,
                ]);

                /*
                 * Actualizar los acumulados.
                 */
                $detalle->update([
                    'cantidad_devuelta' => CantidadInventario::decimal($nuevaCantidadDevuelta),
                    'estado' => $completado ? 'devuelto' : 'prestado',
                    'fecha_devolucion' => $completado ? $fecha : null,
                    'recibido_por' => $completado ? Auth::id() : null,
                    'observaciones_devolucion' => $completado
                            ? ($observaciones !== ''
                                ? $observaciones
                                : null)
                            : null,
                ]);
            }

            /*
             * El préstamo solo se completa
             * cuando todos sus detalles están devueltos.
             */
            $quedanPendientes = PrestamoDetalle::query()
                ->where('prestamo_id', $prestamo->id)
                ->where('estado', 'prestado')
                ->exists();

            if (! $quedanPendientes) {
                $prestamo->update([
                    'estado' => 'completado',
                ]);
            }

            return $quedanPendientes;
        }, 3);

        $this->cerrarModal();
        $this->resetPage();

        $this->notificarExito(
            $pendientes ? 'Devolución parcial' : 'Devolución completa',
            $pendientes ? 'Se registró la devolución. Aún quedan artículos pendientes.' : 'Se recibieron todos los artículos y se completó el préstamo.'
        );
    }

    public function render(DevolucionesTable $table): View
    {
        if ($this->mostrarModal) {
            Gate::authorize('movimientos.devoluciones.registrar');
        }

        $filters = [
            'tipoArticulo' => $this->tipoArticulo,
            'filtroEstado' => $this->filtroEstado,
            'desde' => $this->desde,
            'hasta' => $this->hasta,
            'destino' => $this->destino,
            'orden' => $this->orden,
            'tipoFecha' => $this->tipoFecha,
        ];
        $filterErrors = Validator::make($filters, DevolucionesTable::filterRules($filters), DevolucionesTable::FILTER_MESSAGES)->errors();
        $query = $table->query($filterErrors->isEmpty() ? [...$filters, 'buscar' => $this->buscar] : []);
        if ($filterErrors->isNotEmpty()) {
            $query->whereRaw('1 = 0');
        }
        $prestamos = $query->paginate(10);
        $destinationOptions = Departamento::query()->orderBy('nombre')->orderBy('id')->pluck('nombre', 'id')->all();

        $prestamoSeleccionado = null;

        if ($this->mostrarModal && $this->prestamoId !== null) {
            $prestamoSeleccionado = Prestamo::query()
                ->with([
                    'departamentoDestino',
                    'detalles' => fn ($query) => $query->where('estado', 'prestado'),
                    'detalles.herramienta.unidadMedida',
                    'detalles.equipo.marca',
                    'detalles.equipo.tipoEquipo',
                ])
                ->find($this->prestamoId);
        }

        return view(
            'livewire.movimientos.devoluciones.index',
            compact('prestamos', 'prestamoSeleccionado', 'filters', 'filterErrors', 'destinationOptions')
        );
    }
}
