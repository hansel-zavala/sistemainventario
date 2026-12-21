<?php

namespace App\Livewire\Taller\Diagnostico;

use App\Livewire\NotificaOperaciones;
use App\Models\DiagnosticoTaller;
use App\Models\ServicioTaller;
use App\Models\User;
use App\Services\Administracion\Auditorias\RegistrarAuditoria;
use App\Services\Inventario\EquiposTecnologicos\RegistrarEquipo;
use App\Services\Taller\Diagnostico\DiagnosticosTallerTable;
use App\Services\Taller\EncabezadosEmitidos;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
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

    #[Url]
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
    public ?ServicioTaller $servicio = null;

    #[Locked]
    public ?int $servicioAtencionId = null;

    /** @var array<string, string|null> */
    #[Locked]
    public array $equipo = [];

    /** @var array{fecha: string, descripcion_fallo: string, tecnico_asignado: string}|array{} */
    #[Locked]
    public array $datosOriginales = [];

    #[Locked]
    public string $departamentoDiagnostico = '';

    #[Locked]
    public ?int $servicioGuardadoId = null;

    public string $fecha = '';

    public string $tecnicoId = '';

    public string $descripcionFallo = '';

    public function boot(): void
    {
        Gate::authorize('taller.diagnostico.ver');
        Gate::authorize('acceder-taller');
    }

    public function mount(RegistrarEquipo $registro, ?ServicioTaller $servicioAtencion = null): void
    {
        $this->visibleColumns = array_keys(DiagnosticosTallerTable::COLUMNS);
        if ($servicioAtencion?->exists) {
            $this->servicioAtencionId = $servicioAtencion->id;
            $this->abrirDiagnostico($servicioAtencion->id, $registro);
        }
    }

    public function updating(string $property): void
    {
        if ($property === 'buscar' || in_array($property, DiagnosticosTallerTable::FILTERS, true)) {
            $this->resetPage();
        }
    }

    public function removeFilter(string $filter): void
    {
        abort_unless(in_array($filter, DiagnosticosTallerTable::FILTERS, true), 422);

        $this->reset($filter);
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(DiagnosticosTallerTable::FILTERS);
        $this->resetPage();
    }

    /** @param array<array-key, mixed> $columns */
    public function setVisibleColumns(array $columns): void
    {
        $validColumns = array_values(array_intersect(array_keys(DiagnosticosTallerTable::COLUMNS), array_filter($columns, 'is_string')));
        if ($validColumns !== []) {
            $this->visibleColumns = $validColumns;
        }
    }

    public function toggleColumn(string $column): void
    {
        abort_unless(isset(DiagnosticosTallerTable::COLUMNS[$column]), 422);

        $this->setVisibleColumns(in_array($column, $this->visibleColumns, true)
            ? array_diff($this->visibleColumns, [$column])
            : [...$this->visibleColumns, $column]);
    }

    public function sortBy(string $columna): void
    {
        abort_unless(isset(DiagnosticosTallerTable::COLUMNS[$columna]), 422);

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

    public function abrirDiagnostico(int $servicioId, RegistrarEquipo $registro): void
    {
        Gate::authorize('taller.diagnostico.crear');
        $this->cerrarDiagnostico();
        $servicio = ServicioTaller::query()->withExists('diagnostico')->findOrFail($servicioId);
        $this->autorizarDiagnosticoAtencion($servicio);

        if ($servicio->diagnostico_exists) {
            $this->mostrarResultado($servicio, 'Esta hoja de servicio ya tiene un diagnóstico.', 'info');

            return;
        }

        $this->servicio = $servicio;
        $this->departamentoDiagnostico = $servicio->departamento;
        $this->equipo = [
            ...$servicio->only(['tipo_aparato', 'marca', 'modelo', 'numero_serie', 'numero_inventario']),
            'color' => $registro->colorDeHojaServicio($servicio),
        ];
        $this->fecha = today()->toDateString();
        $this->tecnicoId = self::TECNICO_DE_LA_HOJA;
    }

    public function editarDiagnostico(int $servicioId): void
    {
        Gate::authorize('taller.diagnostico.editar');
        abort_if($this->servicioAtencionId !== null, 403);
        $this->cerrarDiagnostico();
        $servicio = ServicioTaller::query()->findOrFail($servicioId);
        $diagnostico = $servicio->diagnostico()->firstOrFail();

        $this->servicio = $servicio;
        $this->departamentoDiagnostico = $diagnostico->departamento;
        $this->equipo = $diagnostico->only(DiagnosticoTaller::CAMPOS_EQUIPO);
        $this->datosOriginales = $this->datosEditables($diagnostico);
        $this->fecha = $this->datosOriginales['fecha'];
        $this->descripcionFallo = $this->datosOriginales['descripcion_fallo'];
        $this->tecnicoId = self::TECNICO_GUARDADO;
    }

    public function cerrarDiagnostico(): void
    {
        $this->reset('servicio', 'equipo', 'fecha', 'tecnicoId', 'descripcionFallo', 'datosOriginales', 'departamentoDiagnostico');
        $this->resetValidation();
    }

    public function guardar(EncabezadosEmitidos $encabezados): void
    {
        Gate::authorize($this->datosOriginales === [] ? 'taller.diagnostico.crear' : 'taller.diagnostico.editar');
        abort_if($this->servicio === null, 409);
        $servicio = $this->servicio;
        $tecnicos = $this->tecnicos($servicio);
        $this->descripcionFallo = trim($this->descripcionFallo);

        $datos = $this->validarFormulario([
            'fecha' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'tecnicoId' => ['required', Rule::in(array_keys($tecnicos))],
            'descripcionFallo' => ['required', 'string', 'max:3000'],
        ], [
            'required' => 'Completa este campo.',
            'date_format' => 'Indica una fecha válida.',
            'fecha.after_or_equal' => 'Indica una fecha válida.',
            'tecnicoId.in' => 'Selecciona un técnico disponible.',
            'max' => 'Usa hasta :max caracteres.',
        ]);

        $cambios = [
            'fecha' => $datos['fecha'],
            'descripcion_fallo' => $datos['descripcionFallo'],
            'tecnico_asignado' => $tecnicos[$datos['tecnicoId']],
        ];
        if ($this->datosOriginales !== []) {
            $this->guardarEdicion($servicio, $cambios);

            return;
        }

        $diagnostico = DB::transaction(function () use ($servicio, $cambios, $encabezados): DiagnosticoTaller {
            if ($this->servicioAtencionId !== null) {
                $servicio = ServicioTaller::query()->lockForUpdate()->findOrFail($servicio->id);
                $this->autorizarDiagnosticoAtencion($servicio);
            }

            $diagnostico = $servicio->diagnostico()->createOrFirst(['servicio_id' => $servicio->id], [
                ...$this->equipo,
                ...$cambios,
                'registrado_por' => Auth::id(),
                'departamento' => $this->departamentoDiagnostico,
            ]);
            if ($diagnostico->wasRecentlyCreated) {
                $diagnostico->encabezado_emitido_id = $encabezados->fijar();
                $diagnostico->save();
                RegistrarAuditoria::creacion($diagnostico->refresh(), array_keys(DiagnosticoTaller::CAMPOS_HISTORIAL));
            }

            return $diagnostico;
        }, 3);

        $this->mostrarResultado($servicio, $diagnostico->wasRecentlyCreated
            ? 'Diagnóstico registrado.'
            : 'Esta hoja de servicio ya tiene un diagnóstico.', $diagnostico->wasRecentlyCreated ? 'success' : 'info');
    }

    /** @param array{fecha: string, descripcion_fallo: string, tecnico_asignado: string} $datos */
    private function guardarEdicion(ServicioTaller $servicio, array $datos): void
    {
        $actualizado = DB::transaction(function () use ($servicio, $datos): bool {
            $diagnostico = $servicio->diagnostico()->lockForUpdate()->firstOrFail();
            $actuales = $this->datosEditables($diagnostico);
            if ($actuales === $datos) {
                return false;
            }
            if ($actuales !== $this->datosOriginales) {
                throw ValidationException::withMessages([
                    'diagnostico' => 'El diagnóstico cambió mientras lo editabas. Vuelve a abrirlo para revisar los datos actuales.',
                ]);
            }
            if ($datos['fecha'] === $actuales['fecha']) {
                unset($datos['fecha']);
            }

            return RegistrarAuditoria::guardarActualizacion(
                $diagnostico->fill($datos), array_keys(DiagnosticoTaller::CAMPOS_HISTORIAL),
            );
        }, 3);

        $this->mostrarResultado($servicio, $actualizado ? 'Cambios del diagnóstico guardados.' : 'El diagnóstico sigue sin cambios.', $actualizado ? 'success' : 'info');
    }

    /** @return array{fecha: string, descripcion_fallo: string, tecnico_asignado: string} */
    private function datosEditables(DiagnosticoTaller $diagnostico): array
    {
        return [
            'fecha' => $diagnostico->fecha->toDateString(),
            'descripcion_fallo' => $diagnostico->descripcion_fallo,
            'tecnico_asignado' => $diagnostico->tecnico_asignado,
        ];
    }

    public function render(DiagnosticosTallerTable $table): View
    {
        $formulario = [
            'equipoPrecargado' => $this->servicio === null ? [] : (new DiagnosticoTaller($this->equipo))->datosEquipo(),
            'tecnicos' => $this->servicio === null ? [] : $this->tecnicos($this->servicio),
        ];
        if ($this->servicioAtencionId !== null) {
            return view('livewire.taller.diagnostico.atencion', $formulario);
        }

        $filters = $this->only(DiagnosticosTallerTable::FILTERS);
        $filterErrors = Validator::make($filters, DiagnosticosTallerTable::filterRules($filters), DiagnosticosTallerTable::FILTER_MESSAGES)->errors();
        $query = $table->query($filterErrors->isEmpty() ? [
            ...$filters,
            'buscar' => $this->buscar,
            'sortColumn' => $this->sortColumn,
            'sortDirection' => $this->sortDirection,
        ] : []);
        if ($filterErrors->isNotEmpty()) {
            $query->whereRaw('1 = 0');
        }

        return view('livewire.taller.diagnostico.index', [
            'servicios' => $query->paginate(12),
            'columnas' => DiagnosticosTallerTable::COLUMNS,
            'filters' => $filters,
            'filterErrors' => $filterErrors,
            'filterOptions' => $table->filterOptions(),
            ...$formulario,
        ]);
    }

    private function autorizarDiagnosticoAtencion(ServicioTaller $servicio): void
    {
        if ($this->servicioAtencionId === null) {
            return;
        }

        abort_unless($servicio->id === $this->servicioAtencionId && $servicio->diagnostico_requerido === true, 403);
        $ingreso = $servicio->ingreso;
        abort_unless($ingreso?->emitido() && $ingreso->firmado(), 403);
        abort_if($servicio->paseSalida()->exists() && ! $servicio->diagnostico()->exists(), 409);
    }

    private function mostrarResultado(ServicioTaller $servicio, string $mensaje, string $tipo): void
    {
        $this->notificarResultado('Diagnóstico técnico', $mensaje, $tipo, $this->servicioAtencionId !== null);
        if ($this->servicioAtencionId !== null) {
            $this->redirectRoute('taller.atencion.ver', ['ingreso' => $servicio->ingreso_id, 'etapa' => 'pase']);

            return;
        }

        $this->cerrarDiagnostico();
        $this->servicioGuardadoId = $servicio->id;
    }

    /** @return array<array-key, string> */
    private function tecnicos(ServicioTaller $servicio): array
    {
        $opciones = [self::TECNICO_DE_LA_HOJA => $servicio->tecnico_asignado] + User::disponiblesParaTaller()
            ->where('name', '<>', $servicio->tecnico_asignado)
            ->orderBy('name')->orderBy('id')->pluck('name', 'id')->all();
        if ($this->datosOriginales === []) {
            return $opciones;
        }

        $guardado = $this->datosOriginales['tecnico_asignado'];

        return [self::TECNICO_GUARDADO => $guardado] + array_diff($opciones, [$guardado]);
    }
}
