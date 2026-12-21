<?php

namespace App\Livewire\Taller\Salidas;

use App\Livewire\NotificaOperaciones;
use App\Models\PaseSalida;
use App\Models\ServicioTaller;
use App\Models\User;
use App\Services\Administracion\Auditorias\RegistrarAuditoria;
use App\Services\Inventario\EquiposTecnologicos\RegistrarEquipo;
use App\Services\Taller\ConsecutivosTaller;
use App\Services\Taller\EncabezadosEmitidos;
use App\Services\Taller\Salidas\PasesSalidaTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class Index extends Component
{
    use NotificaOperaciones;
    use WithPagination;

    private const TECNICO_DE_LA_HOJA = 'hoja';

    private const TECNICO_GUARDADO = 'guardado';

    public string $buscar = '';

    public string $tipoEquipo = '';

    public string $departamento = '';

    public string $tecnico = '';

    public string $estado = '';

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
    public bool $historial = false;

    #[Locked]
    public ?ServicioTaller $servicio = null;

    #[Locked]
    public ?int $servicioAtencionId = null;

    /** @var array<string, string|null> */
    #[Locked]
    public array $datosEquipo = [];

    #[Locked]
    public ?PaseSalida $paseEditando = null;

    /** @var array{fecha_salida: string, destino: string, responsable: string, tecnico_asignado: string, justificacion: string}|array{} */
    #[Locked]
    public array $datosOriginales = [];

    public string $fechaSalida = '';

    public string $destino = '';

    public string $responsable = '';

    public string $tecnicoId = '';

    public string $justificacion = '';

    public function boot(): void
    {
        Gate::authorize('taller.pases.ver');
        Gate::authorize('acceder-taller');
    }

    public function mount(RegistrarEquipo $registro, ?ServicioTaller $servicioAtencion = null): void
    {
        $this->visibleColumns = array_keys(PasesSalidaTable::COLUMNS);
        $this->historial = request()->routeIs('taller.salidas.historial');

        if ($servicioAtencion?->exists) {
            $this->servicioAtencionId = $servicioAtencion->id;
            $this->abrirPase($servicioAtencion->id, $registro);

            return;
        }

        $servicioId = request()->integer('servicio');
        if (! $this->historial && $servicioId > 0) {
            $this->abrirPase($servicioId, $registro);
        }
    }

    public function updating(string $property): void
    {
        if ($property === 'buscar' || in_array($property, PasesSalidaTable::FILTERS, true)) {
            $this->resetPage();
        }
    }

    public function removeFilter(string $filter): void
    {
        abort_unless(in_array($filter, PasesSalidaTable::FILTERS, true), 422);

        $this->reset($filter);
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(PasesSalidaTable::FILTERS);
        $this->resetPage();
    }

    /** @param array<array-key, mixed> $columns */
    public function setVisibleColumns(array $columns): void
    {
        $validColumns = array_values(array_intersect(array_keys(PasesSalidaTable::COLUMNS), array_filter($columns, 'is_string')));
        if ($validColumns !== []) {
            $this->visibleColumns = $validColumns;
        }
    }

    public function toggleColumn(string $column): void
    {
        abort_unless(isset(PasesSalidaTable::COLUMNS[$column]), 422);

        $this->setVisibleColumns(in_array($column, $this->visibleColumns, true)
            ? array_diff($this->visibleColumns, [$column])
            : [...$this->visibleColumns, $column]);
    }

    public function sortBy(string $columna): void
    {
        abort_unless(isset(PasesSalidaTable::COLUMNS[$columna]), 422);

        if ($this->sortColumn !== $columna) {
            $this->sortColumn = $columna;
            $this->sortDirection = 'asc';
        } elseif ($this->sortDirection === 'asc') {
            $this->sortDirection = 'desc';
        } else {
            $this->reset('sortColumn', 'sortDirection');
        }

        $this->resetPage();
    }

    public function abrirPase(int $servicioId, RegistrarEquipo $registro): void
    {
        Gate::authorize('taller.pases.crear');
        abort_if($this->historial, 409);
        $this->cerrarPase();

        $servicio = ServicioTaller::query()->with('paseSalida:id,servicio_id,consecutivo')->findOrFail($servicioId);
        $this->autorizarPaseAtencion($servicio);
        if ($servicio->paseSalida !== null) {
            $this->mostrarPase($servicio->paseSalida, $servicio);

            return;
        }

        $this->servicio = $servicio;
        $this->datosEquipo = [
            ...$servicio->only(['marca', 'modelo', 'numero_serie', 'numero_inventario']),
            'tipo_equipo' => $servicio->tipo_aparato,
            'color' => $registro->colorDeHojaServicio($servicio),
        ];
        $this->fechaSalida = today()->toDateString();
        $this->destino = $servicio->departamento;
        $this->responsable = filled($servicio->recibido_por) ? $servicio->recibido_por : $servicio->usuario;
        $this->tecnicoId = self::TECNICO_DE_LA_HOJA;
    }

    public function cerrarPase(): void
    {
        $this->reset('servicio', 'datosEquipo', 'fechaSalida', 'destino', 'responsable', 'tecnicoId', 'justificacion', 'paseEditando', 'datosOriginales');
        $this->resetValidation();
    }

    public function editarPase(int $paseId): void
    {
        Gate::authorize('taller.pases.editar');
        abort_if($this->servicioAtencionId !== null, 403);
        $pase = PaseSalida::query()->findOrFail($paseId);
        $this->cerrarPase();

        $this->paseEditando = $pase;
        $this->servicio = $pase->servicio_id === null ? null : ServicioTaller::query()->findOrFail($pase->servicio_id);
        $this->datosEquipo = $pase->only(array_keys(PaseSalida::CAMPOS_EQUIPO));
        $this->datosOriginales = $this->datosEditables($pase);
        $this->fechaSalida = $this->datosOriginales['fecha_salida'];
        $this->destino = $this->datosOriginales['destino'];
        $this->responsable = $this->datosOriginales['responsable'];
        $this->tecnicoId = self::TECNICO_GUARDADO;
        $this->justificacion = $this->datosOriginales['justificacion'];
    }

    public function guardar(EncabezadosEmitidos $encabezados, ConsecutivosTaller $consecutivos): void
    {
        Gate::authorize($this->paseEditando === null ? 'taller.pases.crear' : 'taller.pases.editar');
        abort_if($this->servicio === null && $this->paseEditando === null, 409);

        $tecnicos = $this->tecnicos();
        $this->destino = trim($this->destino);
        $this->responsable = trim($this->responsable);
        $this->justificacion = trim($this->justificacion);
        $datos = $this->validarFormulario([
            'fechaSalida' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'destino' => ['required', 'string', 'max:255'],
            'responsable' => ['required', 'string', 'max:255'],
            'tecnicoId' => ['required', Rule::in(array_keys($tecnicos))],
            'justificacion' => ['required', 'string', 'max:1500'],
        ], [
            'required' => 'Completa este campo.',
            'date_format' => 'Indica una fecha válida.',
            'fechaSalida.after_or_equal' => 'Indica una fecha válida.',
            'in' => 'Selecciona un técnico disponible.',
            'max' => 'Usa hasta :max caracteres.',
        ]);

        $campos = [
            'fecha_salida' => $datos['fechaSalida'],
            'destino' => $datos['destino'],
            'responsable' => $datos['responsable'],
            'tecnico_asignado' => $tecnicos[$datos['tecnicoId']],
            'justificacion' => $datos['justificacion'],
        ];

        if ($this->paseEditando === null) {
            $pase = $this->crearPase($this->servicio, $campos, $encabezados, $consecutivos);
            $this->mostrarPase($pase, $this->servicio);

            return;
        }

        [$pase, $cambio] = $this->guardarEdicion($this->paseEditando->id, $campos);
        $this->mostrarPase($pase, $this->servicio, $cambio);
    }

    /** @param array{fecha_salida: string, destino: string, responsable: string, tecnico_asignado: string, justificacion: string} $campos */
    private function crearPase(ServicioTaller $servicio, array $campos, EncabezadosEmitidos $encabezados, ConsecutivosTaller $consecutivos): PaseSalida
    {
        return DB::transaction(function () use ($servicio, $campos, $encabezados, $consecutivos): PaseSalida {
            if ($this->servicioAtencionId !== null) {
                $servicio = ServicioTaller::query()->lockForUpdate()->findOrFail($servicio->id);
                $this->autorizarPaseAtencion($servicio);
            }

            $pase = $servicio->paseSalida()->createOrFirst(['servicio_id' => $servicio->id], [
                ...$this->datosEquipo,
                ...$campos,
                'token' => (string) Str::uuid(),
                'ingreso_id' => $servicio->ingreso_id,
                'equipo_id' => $servicio->ingreso?->equipo_id,
                'registrado_por' => Auth::id(),
            ]);
            if ($pase->wasRecentlyCreated) {
                $pase->consecutivo = $consecutivos->asignar(ConsecutivosTaller::PASE_SALIDA, $pase->id);
                $pase->encabezado_emitido_id = $encabezados->fijar();
                $pase->save();
                RegistrarAuditoria::creacion($pase->refresh(), array_keys(PaseSalida::CAMPOS_HISTORIAL));
            }

            return $pase;
        }, 3);
    }

    /**
     * @param  array{fecha_salida: string, destino: string, responsable: string, tecnico_asignado: string, justificacion: string}  $campos
     * @return array{PaseSalida, bool}
     */
    private function guardarEdicion(int $paseId, array $campos): array
    {
        return DB::transaction(function () use ($paseId, $campos): array {
            $pase = PaseSalida::query()->lockForUpdate()->findOrFail($paseId);
            $actuales = $this->datosEditables($pase);
            if ($actuales === $campos) {
                return [$pase, false];
            }
            if ($actuales !== $this->datosOriginales) {
                throw ValidationException::withMessages([
                    'pase' => 'El pase cambió mientras lo editabas. Vuelve a abrirlo para revisar los datos actuales.',
                ]);
            }
            if ($campos['fecha_salida'] === $actuales['fecha_salida']) {
                unset($campos['fecha_salida']);
            }

            $cambio = RegistrarAuditoria::guardarActualizacion($pase->fill($campos), array_keys(PaseSalida::CAMPOS_HISTORIAL));

            return [$pase, $cambio];
        }, 3);
    }

    /** @return array{fecha_salida: string, destino: string, responsable: string, tecnico_asignado: string, justificacion: string} */
    private function datosEditables(PaseSalida $pase): array
    {
        return [
            'fecha_salida' => $pase->fecha_salida->toDateString(),
            'destino' => $pase->destino,
            'responsable' => $pase->responsable,
            'tecnico_asignado' => $pase->tecnico_asignado,
            'justificacion' => $pase->justificacion,
        ];
    }

    public function render(PasesSalidaTable $table): View
    {
        if ($this->historial) {
            Gate::authorize('taller.pases.historial');
        }
        if ($this->servicioAtencionId !== null) {
            return view('livewire.taller.salidas.atencion', [
                'tecnicos' => $this->servicio === null ? [] : $this->tecnicos(),
            ]);
        }

        if ($this->historial) {
            return $this->renderHistorial();
        }

        $filters = $this->only(PasesSalidaTable::FILTERS);
        $filterErrors = Validator::make($filters, PasesSalidaTable::filterRules($filters), PasesSalidaTable::FILTER_MESSAGES)->errors();
        $query = $table->query($filterErrors->isEmpty() ? [
            ...$filters,
            'buscar' => $this->buscar,
            'sortColumn' => $this->sortColumn,
            'sortDirection' => $this->sortDirection,
        ] : []);
        if ($filterErrors->isNotEmpty()) {
            $query->whereRaw('1 = 0');
        }

        return view('livewire.taller.salidas.index', [
            'servicios' => $query->with('paseSalida:id,servicio_id,consecutivo')->paginate(12),
            'columnas' => PasesSalidaTable::COLUMNS,
            'filters' => $filters,
            'filterErrors' => $filterErrors,
            'filterOptions' => $table->filterOptions(),
            'tienePasesAnteriores' => PaseSalida::query()->whereNull('servicio_id')->exists(),
            'tecnicos' => $this->servicio === null && $this->paseEditando === null ? [] : $this->tecnicos(),
        ]);
    }

    private function renderHistorial(): View
    {
        $buscar = mb_substr(trim($this->buscar), 0, 100);
        $pases = PaseSalida::query()->whereNull('servicio_id')
            ->when($buscar !== '', function (Builder $consulta) use ($buscar): void {
                $consulta->where(function (Builder $campos) use ($buscar): void {
                    $campos->whereLike('numero_inventario', '%'.$buscar.'%')
                        ->orWhereLike('numero_serie', '%'.$buscar.'%')
                        ->orWhereLike('destino', '%'.$buscar.'%');
                    if (preg_match('/^(?:PS-)?([0-9]{1,18})$/i', $buscar, $folio)) {
                        $campos->orWhereRaw('COALESCE(consecutivo, id) = ?', [(int) $folio[1]]);
                    }
                });
            })
            ->latest('id')->paginate(10);

        return view('livewire.taller.salidas.historial', [
            'pases' => $pases,
            'tecnicos' => $this->paseEditando === null ? [] : $this->tecnicos(),
        ]);
    }

    private function autorizarPaseAtencion(ServicioTaller $servicio): void
    {
        if ($this->servicioAtencionId === null) {
            return;
        }

        abort_unless($servicio->id === $this->servicioAtencionId, 403);
        $servicio->loadMissing(['ingreso', 'diagnostico:id,servicio_id', 'paseSalida:id,servicio_id,consecutivo']);
        $ingreso = $servicio->ingreso;
        abort_unless($ingreso?->emitido() && $ingreso->firmado() && $servicio->puedeAvanzarAPase(), 403);
    }

    private function mostrarPase(PaseSalida $pase, ?ServicioTaller $servicio, ?bool $editado = null): void
    {
        $mensaje = match (true) {
            $editado === true => 'Cambios guardados en el pase '.$pase->folio().'.',
            $editado === false => 'El pase '.$pase->folio().' sigue sin cambios.',
            $pase->wasRecentlyCreated => 'Pase de salida '.$pase->folio().' emitido.',
            default => 'El pase '.$pase->folio().' ya estaba registrado.',
        };
        if ($this->servicioAtencionId !== null) {
            $this->notificarResultado('Pase de salida', $mensaje, $editado || $pase->wasRecentlyCreated ? 'success' : 'info', redirigir: true);
            $this->redirectRoute('taller.atencion.ver', ['ingreso' => $servicio->ingreso_id, 'etapa' => 'documentos']);

            return;
        }

        session()->flash('pase_impresion_'.$pase->id, $mensaje);
        $this->redirectRoute('taller.salidas.imprimir', $pase);
    }

    /** @return array<array-key, string> */
    private function tecnicos(): array
    {
        $tecnicoHoja = $this->servicio?->tecnico_asignado;
        $opciones = User::disponiblesParaTaller()->orderBy('name')->orderBy('id')->pluck('name', 'id')->all();
        if ($tecnicoHoja !== null) {
            $opciones = [self::TECNICO_DE_LA_HOJA => $tecnicoHoja] + array_diff($opciones, [$tecnicoHoja]);
        }
        if ($this->datosOriginales === []) {
            return $opciones;
        }

        $guardado = $this->datosOriginales['tecnico_asignado'];

        return [self::TECNICO_GUARDADO => $guardado] + array_diff($opciones, [$guardado]);
    }
}
