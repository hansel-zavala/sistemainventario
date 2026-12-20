<?php

namespace App\Livewire\Movimientos\Prestamos;

use App\Livewire\NotificaOperaciones;
use App\Models\Departamento;
use App\Models\Equipo;
use App\Models\Herramienta;
use App\Models\Prestamo;
use App\Models\PrestamoDetalle;
use App\Services\Inventario\CantidadInventario;
use App\Services\Movimientos\MovimientosTable;
use App\Services\Movimientos\Prestamos\FirmaPrestamo;
use App\Services\Movimientos\Prestamos\PrestamosTable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class Index extends Component
{
    use NotificaOperaciones;
    use WithFileUploads;
    use WithPagination;

    #[Locked]
    public ?int $firmaId = null;

    public ?TemporaryUploadedFile $archivo = null;

    public bool $confirmarFirma = false;

    private const FILTERS = ['filtroEstado', 'tipoArticulo', 'desde', 'hasta', 'destino', 'orden'];

    public string $tipoArticulo = '';

    public string $desde = '';

    public string $hasta = '';

    public string $destino = '';

    public string $orden = MovimientosTable::DEFAULT_ORDER;

    public string $buscar = '';

    #[Url]
    public string $filtroEstado = '';

    #[Locked]
    public bool $mostrarModal = false;

    public string $departamentoDestinoId = '';

    public string $personaRecibe = '';

    public string $fechaPrevistaDevolucion = '';

    public string $observaciones = '';

    public array $activosSeleccionados = [];

    public function boot(): void
    {
        Gate::authorize('movimientos.prestamos.ver');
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
            $this->nuevoPrestamo();
        }
    }

    public function nuevoPrestamo(): void
    {
        Gate::authorize('movimientos.prestamos.registrar');
        $this->resetFormulario();
        $this->resetValidation();
        $this->agregarActivo();
        $this->mostrarModal = true;
    }

    public function cerrarModal(): void
    {
        $this->mostrarModal = false;
        $this->resetFormulario();
        $this->resetValidation();
    }

    private function resetFormulario(): void
    {
        $this->departamentoDestinoId = '';
        $this->personaRecibe = '';
        $this->fechaPrevistaDevolucion = '';
        $this->observaciones = '';
        $this->activosSeleccionados = [];
    }

    public function agregarActivo(): void
    {
        Gate::authorize('movimientos.prestamos.registrar');
        $this->activosSeleccionados[] = [
            'tipo' => '',
            'item_id' => '',
            'cantidad' => '1',
        ];
    }

    public function eliminarActivo(int $indice): void
    {
        Gate::authorize('movimientos.prestamos.registrar');
        if (count($this->activosSeleccionados) <= 1) {
            return;
        }

        unset($this->activosSeleccionados[$indice]);

        $this->activosSeleccionados = array_values(
            $this->activosSeleccionados
        );

        $this->resetValidation();
    }

    public function updatedActivosSeleccionados(
        $valor,
        string $clave
    ): void {
        Gate::authorize('movimientos.prestamos.registrar');
        if (str_ends_with($clave, '.tipo')) {
            $indice = (int) explode('.', $clave)[0];

            if (isset($this->activosSeleccionados[$indice])) {
                $this->activosSeleccionados[$indice]['item_id'] = '';
                $this->activosSeleccionados[$indice]['cantidad'] = '1';
            }
        }
    }

    protected function rules(): array
    {
        return [
            'departamentoDestinoId' => [
                'required', 'integer', 'exists:departamentos,id',
            ],
            'personaRecibe' => [
                'required', 'string', 'max:150',
            ],
            'fechaPrevistaDevolucion' => [
                'required', 'date_format:Y-m-d\TH:i',
            ],
            'observaciones' => [
                'nullable', 'string', 'max:2000',
            ],
            'activosSeleccionados' => [
                'required', 'array', 'min:1', 'max:30',
            ],
            'activosSeleccionados.*.tipo' => [
                'required',
                'in:herramienta_individual,herramienta_cantidad,equipo',
            ],
            'activosSeleccionados.*.item_id' => [
                'required', 'integer', 'min:1',
            ],
            'activosSeleccionados.*.cantidad' => [
                'required', 'numeric', 'gt:0', 'max:9999999999.99',
                'decimal:0,2',
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'departamentoDestinoId.required' => 'Seleccione el departamento destino.',
            'departamentoDestinoId.exists' => 'El departamento seleccionado no es válido.',
            'personaRecibe.required' => 'Ingrese la persona responsable del préstamo.',
            'fechaPrevistaDevolucion.required' => 'Indique la fecha y hora prevista de devolución.',
            'fechaPrevistaDevolucion.date_format' => 'La fecha y hora no tienen un formato válido.',
            'activosSeleccionados.*.tipo.required' => 'Seleccione el tipo de activo.',
            'activosSeleccionados.*.item_id.required' => 'Seleccione el activo.',
            'activosSeleccionados.*.cantidad.required' => 'Ingrese la cantidad.',
            'activosSeleccionados.*.cantidad.gt' => 'La cantidad debe ser mayor que cero.',
            'activosSeleccionados.*.cantidad.decimal' => 'La cantidad admite hasta dos decimales.',
        ];
    }

    private function campoErrorActivo(
        string $tipo,
        int $id
    ): string {
        foreach ($this->activosSeleccionados as $indice => $activo) {
            if (
                $activo['tipo'] === $tipo
                && (int) $activo['item_id'] === $id
            ) {
                return "activosSeleccionados.$indice.cantidad";
            }
        }

        return 'activosSeleccionados';
    }

    public function guardarPrestamo(): void
    {
        Gate::authorize('movimientos.prestamos.registrar');
        $this->validarFormulario();

        $fecha = Carbon::createFromFormat(
            '!Y-m-d\TH:i',
            $this->fechaPrevistaDevolucion
        );

        if ($fecha->lessThanOrEqualTo(now())) {
            $this->addError(
                'fechaPrevistaDevolucion',
                'La fecha y hora deben ser posteriores al momento actual.'
            );

            return;
        }

        // Impedir repetir un activo en una operación.
        $vistos = [];

        foreach ($this->activosSeleccionados as $indice => $activo) {
            $clave = ($activo['tipo'] === 'equipo' ? 'equipo' : 'herramienta').':'.(int) $activo['item_id'];

            if (isset($vistos[$clave])) {
                $this->addError(
                    "activosSeleccionados.$indice.item_id",
                    'Este activo ya está incluido en el préstamo.'
                );
            }

            $vistos[$clave] = true;
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        // Orden uniforme de bloqueo para reducir interbloqueos.
        $ordenados = collect($this->activosSeleccionados)
            ->sortBy(function ($activo) {
                $grupo = $activo['tipo'] === 'equipo'
                    ? '1'
                    : '0';

                return $grupo.':'.
                    str_pad(
                        (string) (int) $activo['item_id'],
                        20,
                        '0',
                        STR_PAD_LEFT
                    );
            })
            ->values();

        $id = DB::transaction(function () use ($fecha, $ordenados): int {
            $detallesValidados = [];

            $departamento = Departamento::query()
                ->whereKey((int) $this->departamentoDestinoId)
                ->where('activo', true)
                ->sharedLock()->first();

            if (! $departamento) {
                throw ValidationException::withMessages([
                    'departamentoDestinoId' => 'Seleccione un departamento activo.',
                ]);
            }

            $informaticaId = $ordenados->contains('tipo', 'equipo')
                ? Departamento::informaticaId(Departamento::query()->where('activo', true)->orderBy('id')->sharedLock()->get(['id', 'nombre', 'activo']))
                : null;

            foreach ($ordenados as $activo) {
                $tipo = $activo['tipo'];
                $id = (int) $activo['item_id'];
                $cantidad = CantidadInventario::centesimas($activo['cantidad']);
                $campoError = $this->campoErrorActivo($tipo, $id);

                if ($tipo === 'equipo') {
                    $equipo = Equipo::query()
                        ->whereKey($id)
                        ->lockForUpdate()
                        ->first();

                    if (! $equipo || ! $equipo->activo) {
                        throw ValidationException::withMessages([
                            $campoError => 'El equipo no está disponible.',
                        ]);
                    }

                    if ($informaticaId === null || $equipo->departamento_id !== $informaticaId) {
                        throw ValidationException::withMessages([
                            $campoError => 'Solo se pueden prestar equipos del Departamento de Informática.',
                        ]);
                    }

                    if ($cantidad !== 100) {
                        throw ValidationException::withMessages([
                            $campoError => 'Cada equipo se presta individualmente (cantidad 1).',
                        ]);
                    }

                    $ocupado = PrestamoDetalle::query()
                        ->where('equipo_id', $id)
                        ->where('estado', 'prestado')
                        ->lockForUpdate()->first(['id']);

                    if ($ocupado) {
                        throw ValidationException::withMessages([
                            $campoError => 'El equipo ya está prestado.',
                        ]);
                    }

                    $detallesValidados[] = [
                        'herramienta_id' => null,
                        'equipo_id' => $id,
                        'cantidad_prestada' => 1,
                        'cantidad_devuelta' => 0,
                        'estado' => 'prestado',
                    ];

                    continue;
                }

                $controlEsperado = $tipo === 'herramienta_individual'
                    ? 'individual'
                    : 'cantidad';

                $herramienta = Herramienta::query()
                    ->whereKey($id)
                    ->where('activo', true)
                    ->where('tipo_control', $controlEsperado)
                    ->lockForUpdate()
                    ->first();

                if (! $herramienta) {
                    throw ValidationException::withMessages([
                        $campoError => 'La herramienta no está disponible o no corresponde al tipo seleccionado.',
                    ]);
                }

                if ($tipo === 'herramienta_individual') {
                    if ($cantidad !== 100) {
                        throw ValidationException::withMessages([
                            $campoError => 'Las herramientas individuales se prestan de una en una.',
                        ]);
                    }

                    $pendiente = PrestamoDetalle::centesimasPendientesParaActualizar($id);

                    if ($pendiente > 0) {
                        throw ValidationException::withMessages([
                            $campoError => 'Esta herramienta individual ya está prestada.',
                        ]);
                    }

                    if ((float) $herramienta->cantidad_actual < 1) {
                        throw ValidationException::withMessages([
                            $campoError => 'La herramienta no tiene existencia disponible.',
                        ]);
                    }
                } else {
                    $permiteDecimales = (bool)
                        $herramienta->unidadMedida()->sharedLock()->first()?->permite_decimales;

                    if (
                        ! $permiteDecimales
                        && $cantidad % 100 !== 0
                    ) {
                        throw ValidationException::withMessages([
                            $campoError => 'La unidad de medida no permite cantidades decimales.',
                        ]);
                    }

                    $pendiente = PrestamoDetalle::centesimasPendientesParaActualizar($id);

                    $disponible = CantidadInventario::centesimas($herramienta->cantidad_actual) - $pendiente;

                    if ($cantidad > $disponible) {
                        throw ValidationException::withMessages([
                            $campoError => 'Existencia insuficiente. Disponible: '.
                                (max(0, $disponible) / 100),
                        ]);
                    }
                }

                $detallesValidados[] = [
                    'herramienta_id' => $id,
                    'equipo_id' => null,
                    'cantidad_prestada' => CantidadInventario::decimal($cantidad),
                    'cantidad_devuelta' => 0,
                    'estado' => 'prestado',
                ];
            }

            if ($fecha->lessThanOrEqualTo(now())) {
                throw ValidationException::withMessages(['fechaPrevistaDevolucion' => 'La fecha y hora deben ser posteriores al momento actual.']);
            }

            $prestamo = Prestamo::create([
                'departamento_destino_id' => (int) $this->departamentoDestinoId,
                'persona_recibe' => trim($this->personaRecibe),
                'fecha_prestamo' => now(),
                'fecha_prevista_devolucion' => $fecha,
                'estado' => 'pendiente_firma',
                'observaciones' => trim($this->observaciones) !== ''
                        ? trim($this->observaciones)
                        : null,
                'registrado_por' => Auth::id(),
            ]);

            foreach ($detallesValidados as $detalle) {
                $prestamo->detalles()->create($detalle);
            }

            return $prestamo->id;
        }, 3);

        $this->cerrarModal();
        $this->resetPage();
        $this->abrirFirma($id);
        $this->notificarExito('Reserva registrada', 'Adjunta la hoja firmada para activar el préstamo antes de entregar los artículos.');
    }

    public function abrirFirma(int $id): void
    {
        Gate::authorize('movimientos.prestamos.registrar');
        Prestamo::query()->where('estado', 'pendiente_firma')->findOrFail($id);
        $this->cerrarFirma();
        $this->firmaId = $id;
    }

    public function cerrarFirma(): void
    {
        $this->reset('firmaId', 'archivo', 'confirmarFirma');
        $this->resetValidation();
    }

    public function adjuntarFirma(FirmaPrestamo $firmas): void
    {
        Gate::authorize('movimientos.prestamos.registrar');
        abort_if($this->firmaId === null, 409);
        $this->validarFormulario([
            'archivo' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'confirmarFirma' => ['accepted'],
        ], [
            'archivo.required' => 'Adjunte la hoja firmada.',
            'archivo.mimes' => 'Adjunte un PDF, JPG o PNG.',
            'archivo.max' => 'El archivo no debe superar los 10 MB.',
            'confirmarFirma.accepted' => 'Confirme que la hoja corresponde a este préstamo y contiene ambas firmas.',
        ]);

        $firmas->adjuntar($this->firmaId, $this->archivo);
        $this->cerrarFirma();
        $this->notificarExito('Préstamo activo', 'Hoja firmada guardada. Ya puedes entregar los artículos.');
    }

    public function cancelarReserva(FirmaPrestamo $firmas): void
    {
        Gate::authorize('movimientos.prestamos.registrar');
        abort_if($this->firmaId === null, 409);
        $firmas->cancelar($this->firmaId);
        $this->cerrarFirma();
        $this->notificarExito('Reserva cancelada', 'Los artículos quedaron disponibles.');
    }

    public function render(PrestamosTable $table): View
    {
        if ($this->mostrarModal || $this->firmaId !== null) {
            Gate::authorize('movimientos.prestamos.registrar');
        }

        $reserva = $this->firmaId === null ? null : Prestamo::findOrFail($this->firmaId);
        $filters = [
            'tipoArticulo' => $this->tipoArticulo,
            'filtroEstado' => $this->filtroEstado,
            'desde' => $this->desde,
            'hasta' => $this->hasta,
            'destino' => $this->destino,
            'orden' => $this->orden,
        ];
        $filterErrors = Validator::make($filters, PrestamosTable::filterRules($filters), PrestamosTable::FILTER_MESSAGES)->errors();
        $prestamos = $this->paginatePrestamos($table, $filters, $filterErrors->isEmpty());

        $destinationDepartments = Departamento::query()->orderBy('nombre')->orderBy('id')->get(['id', 'nombre', 'sigla', 'activo']);
        $departamentos = $destinationDepartments->where('activo', true);
        $destinationOptions = $destinationDepartments->pluck('nombre', 'id')->all();

        $herramientasIndividuales = $this->herramientasIndividualesDisponibles();
        [$herramientasCantidad, $disponiblesCantidad] = $this->herramientasPorCantidadDisponibles();
        $informaticaId = Departamento::informaticaId($departamentos);
        $equipos = $this->equiposDisponibles($informaticaId);

        return view(
            'livewire.movimientos.prestamos.index',
            compact(
                'reserva',
                'prestamos',
                'filters',
                'filterErrors',
                'destinationOptions',
                'departamentos',
                'herramientasIndividuales',
                'herramientasCantidad',
                'disponiblesCantidad',
                'informaticaId',
                'equipos'
            )
        );
    }

    /**
     * @param  array{tipoArticulo: string, filtroEstado: string, desde: string, hasta: string, destino: string, orden: string}  $filters
     * @return LengthAwarePaginator<int, Prestamo>
     */
    private function paginatePrestamos(PrestamosTable $table, array $filters, bool $validFilters): LengthAwarePaginator
    {
        $query = $table->query($validFilters ? [...$filters, 'buscar' => $this->buscar] : []);

        if (! $validFilters) {
            $query->whereRaw('1 = 0');
        }

        return $query->paginate(10);
    }

    /** @return Collection<int, Herramienta> */
    private function herramientasIndividualesDisponibles(): Collection
    {
        return Herramienta::query()
            ->where('activo', true)
            ->where('tipo_control', 'individual')
            ->where('cantidad_actual', '>=', 1)
            ->whereDoesntHave(
                'prestamos',
                fn ($q) => $q->where('estado', 'prestado')
            )
            ->with('marca')
            ->orderBy('nombre')
            ->get();
    }

    /** @return array{Collection<int, Herramienta>, array<int, int|float>} */
    private function herramientasPorCantidadDisponibles(): array
    {
        $query = Herramienta::query()
            ->where('activo', true)
            ->where('tipo_control', 'cantidad')
            ->where('cantidad_actual', '>', 0)
            ->with(['marca', 'unidadMedida']);
        $query->orderBy('nombre');

        /** @var Collection<int, Herramienta> $herramientasCantidad */
        $herramientasCantidad = $query->get();

        // Calcular pendientes en una consulta agrupada.
        $pendientes = PrestamoDetalle::query()
            ->where('estado', 'prestado')
            ->whereNotNull('herramienta_id')
            ->select('herramienta_id')
            ->selectRaw(
                'SUM(cantidad_prestada - cantidad_devuelta) AS total_pendiente'
            )
            ->groupBy('herramienta_id')
            ->pluck('total_pendiente', 'herramienta_id');

        $disponiblesCantidad = [];

        foreach ($herramientasCantidad as $herramienta) {
            $pendiente = (float) (
                $pendientes[$herramienta->id] ?? 0
            );

            $disponiblesCantidad[$herramienta->id] = max(
                0,
                round(
                    (float) $herramienta->cantidad_actual - $pendiente,
                    2
                )
            );
        }

        $herramientasCantidad = $herramientasCantidad->filter(
            fn (Herramienta $herramienta): bool => $disponiblesCantidad[$herramienta->id] > 0
        );

        return [$herramientasCantidad, $disponiblesCantidad];
    }

    /** @return Collection<int, Equipo> */
    private function equiposDisponibles(?int $informaticaId): Collection
    {
        if ($informaticaId === null) {
            return new Collection;
        }

        return Equipo::query()
            ->where('departamento_id', $informaticaId)
            ->where('activo', true)
            ->whereDoesntHave(
                'prestamos',
                fn ($q) => $q->where('estado', 'prestado')
            )
            ->with(['marca', 'tipoEquipo'])
            ->orderBy('numero_inventario')
            ->get();
    }
}
