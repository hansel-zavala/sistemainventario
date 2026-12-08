<?php

namespace App\Livewire\Taller\Servicio;

use App\Models\Departamento;
use App\Models\Equipo;
use App\Models\IngresoTaller;
use App\Models\Marca;
use App\Models\ServicioTaller;
use App\Models\TipoEquipo;
use App\Models\User;
use App\Services\RegistrarCatalogoEquipo;
use App\Services\RegistrarEquipo;
use App\Services\RegistrarIngresoTaller;
use App\Services\ServiciosTallerTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as Validador;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class Index extends Component
{
    use WithPagination;

    private const FILTERS = ['departamento', 'tecnico', 'estado', 'desde', 'hasta'];

    private const IDENTIFICADORES_EQUIPO = ['numero_inventario', 'numero_serie'];

    private const CATALOGOS_RAPIDOS = [
        'departamento' => 'departamento',
        'tipo_aparato' => 'tipo_equipo',
        'marca' => 'marca',
    ];

    public string $buscar = '';

    public string $buscarReferencia = '';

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

    /** @var array<string, string|null> */
    public array $datos = [];

    public string $tecnicoId = '';

    #[Locked]
    public string $tipoCatalogo = '';

    public string $nuevoNombreCatalogo = '';

    public string $nuevaSiglaDepartamento = '';

    #[Locked]
    public ?string $token = null;

    #[Locked]
    public ?IngresoTaller $ingreso = null;

    /** @var array<string, string|null> */
    #[Locked]
    public array $equipoInventario = [];

    #[Locked]
    public ?ServicioTaller $servicioGuardado = null;

    #[Locked]
    public bool $servicioYaExistia = false;

    protected RegistrarEquipo $registroEquipos;

    public function boot(RegistrarEquipo $registroEquipos): void
    {
        Gate::authorize('acceder-taller');
        $this->registroEquipos = $registroEquipos;
    }

    public function mount(): void
    {
        $this->visibleColumns = array_keys(ServiciosTallerTable::COLUMNS);
        $ingresoId = request()->integer('ingreso');
        if ($ingresoId > 0) {
            $this->crearDesdeIngreso($ingresoId);
        }
    }

    public function updating(string $property): void
    {
        if ($property === 'buscar' || in_array($property, self::FILTERS, true)) {
            $this->resetPage();
        }
    }

    public function updatedDatos(mixed $valor, ?string $campo): void
    {
        if ($this->token === null || $this->tieneReferencia() || ! in_array($campo, self::IDENTIFICADORES_EQUIPO, true)) {
            return;
        }

        $propiedad = 'datos.'.$campo;
        $this->resetValidation($propiedad);
        if (is_string($valor) && mb_strlen($valor) <= 100) {
            $mensaje = $this->mensajeIdentificadorDuplicado($campo, $valor);
            if ($mensaje !== null) {
                $this->addError($propiedad, $mensaje);
            }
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
        $this->reset('servicioGuardado', 'servicioYaExistia');
        $this->token = (string) Str::uuid();
        $this->tecnicoId = (string) Auth::id();
    }

    public function crearDesdeIngreso(int $ingresoId): void
    {
        $this->nuevaHoja();
        $this->seleccionarIngreso($ingresoId);
    }

    public function cerrarHoja(): void
    {
        $this->reset('token', 'ingreso', 'equipoInventario', 'buscarReferencia', 'datos', 'tecnicoId');
        $this->cerrarModalCatalogo();
        $this->resetValidation();
    }

    public function abrirModalCatalogo(string $tipo, string $grupo = 'datos'): void
    {
        abort_unless($grupo === 'datos', 422);
        $this->validarCatalogoRapido($tipo);
        $this->cerrarModalCatalogo();
        $this->tipoCatalogo = $tipo;
    }

    public function cerrarModalCatalogo(): void
    {
        $this->reset('tipoCatalogo', 'nuevoNombreCatalogo', 'nuevaSiglaDepartamento');
        $this->resetValidation(['nuevoNombreCatalogo', 'nuevaSiglaDepartamento']);
    }

    public function guardarCatalogoRapido(RegistrarCatalogoEquipo $catalogos): void
    {
        $tipo = $this->tipoCatalogo;
        $campo = $this->validarCatalogoRapido($tipo);
        $this->validate($catalogos->reglas($tipo, false), $catalogos->mensajes());

        $opcion = $catalogos->crear($tipo, $this->nuevoNombreCatalogo, $this->nuevaSiglaDepartamento, null, (int) Auth::id(), requiereCategoria: false);
        $this->datos[$campo] = $opcion->nombre;
        $this->resetValidation('datos.'.$campo);
        $this->cerrarModalCatalogo();
    }

    public function seleccionarIngreso(int $ingresoId): void
    {
        abort_if($this->token === null || $this->tieneReferencia(), 409);

        $ingreso = IngresoTaller::query()->whereNotNull('folio')->findOrFail($ingresoId);
        $servicio = $ingreso->servicio()->first();
        if ($servicio !== null) {
            $this->mostrarHoja($servicio, yaExistia: true);

            return;
        }

        $this->ingreso = $ingreso;
        $this->cerrarModalCatalogo();
        $this->buscarReferencia = '';
        $this->datos = array_replace($this->datos, [
            'departamento' => $ingreso->departamento_nombre,
            'usuario' => $ingreso->entregado_por,
            ...$this->equipoVinculado(),
            'falla_reportada' => $ingreso->motivo,
        ]);
        $this->tecnicoId = (string) ($this->tecnicosDisponibles()->whereKey($ingreso->tecnico_id)->value('id') ?? Auth::id());
        $this->resetValidation();
    }

    public function quitarIngreso(): void
    {
        if ($this->ingreso === null) {
            return;
        }

        $this->datos = array_replace($this->datos, $this->equipoVinculado());
        $this->ingreso = null;
        $opciones = $this->opcionesEquipo();
        foreach ($opciones as $campo => $valores) {
            if (! isset($valores[$this->datos[$campo] ?? ''])) {
                $this->datos[$campo] = null;
            }
        }
        $this->resetValidation();
    }

    public function seleccionarEquipoInventario(int $equipoId, RegistrarIngresoTaller $registro): void
    {
        abort_if($this->token === null || $this->tieneReferencia(), 409);

        $equipo = Equipo::query()->with('departamento:id,nombre')->findOrFail($equipoId);
        $datosInventario = $registro->datosInventario($equipo);
        $this->equipoInventario = [
            'departamento' => $equipo->departamento->nombre,
            'tipo_aparato' => $datosInventario['tipo_equipo'],
            'marca' => $datosInventario['marca'],
            'modelo' => $datosInventario['modelo'],
            'numero_inventario' => $datosInventario['numero_inventario'],
            'numero_serie' => $datosInventario['numero_serie'],
            'descripcion_equipo' => implode(' · ', array_filter(
                [$datosInventario['color'], $equipo->observaciones],
                fn (?string $valor): bool => filled($valor),
            )),
        ];
        $this->datos = array_replace($this->datos, $this->equipoInventario);
        $this->buscarReferencia = '';
        $this->cerrarModalCatalogo();
        $this->resetValidation();
    }

    public function quitarEquipoInventario(): void
    {
        if ($this->equipoInventario === []) {
            return;
        }

        $this->datos = array_diff_key($this->datos, $this->equipoVinculado());
        $this->equipoInventario = [];
        $this->resetValidation();
    }

    public function guardar(): void
    {
        abort_if($this->token === null, 409);
        $servicioExistente = $this->ingreso?->servicio()->first();
        if ($servicioExistente !== null) {
            $this->mostrarHoja($servicioExistente, yaExistia: $servicioExistente->token !== $this->token);

            return;
        }

        $this->datos = array_replace($this->datos, $this->equipoVinculado());
        $opciones = $this->opcionesFormulario();

        $reglas = [
            'datos.departamento' => ['required', 'string', 'max:255', Rule::in(array_keys($opciones['departamento']))],
            'datos.usuario' => ['required', 'string', 'max:255'],
            'datos.entrega_en' => ['required', 'date_format:Y-m-d\TH:i'],
            'datos.tipo_aparato' => ['nullable', 'string', 'max:100'],
            'datos.marca' => ['nullable', 'string', 'max:100'],
            'datos.modelo' => ['nullable', 'string', 'max:100'],
            'datos.numero_inventario' => ['nullable', 'string', 'max:100'],
            'datos.numero_serie' => ['nullable', 'string', 'max:100'],
            'datos.descripcion_equipo' => ['nullable', 'string'],
            'datos.falla_reportada' => ['nullable', 'string', 'max:3000'],
            'datos.accesorios' => ['nullable', 'string', 'max:2000'],
            'datos.trabajo_realizado' => ['required', 'string', 'max:3000'],
            'tecnicoId' => ['required', Rule::in(array_keys($opciones['tecnico_asignado']))],
            'datos.recibido_por' => ['nullable', 'string', 'max:255'],
            'datos.recepcion_en' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ];
        if (! $this->tieneReferencia()) {
            $reglas['datos.descripcion_equipo'][] = 'max:2000';
            foreach (['tipo_aparato', 'marca'] as $campo) {
                $reglas['datos.'.$campo][] = Rule::in(array_keys($opciones[$campo]));
            }

            $this->withValidator(function (Validador $validador): void {
                $validador->after(function (Validador $validador): void {
                    foreach (self::IDENTIFICADORES_EQUIPO as $campo) {
                        $propiedad = 'datos.'.$campo;
                        $valor = $this->datos[$campo] ?? null;
                        if (is_string($valor) && ! $validador->errors()->has($propiedad)) {
                            $mensaje = $this->mensajeIdentificadorDuplicado($campo, $valor);
                            if ($mensaje !== null) {
                                $validador->errors()->add($propiedad, $mensaje);
                            }
                        }
                    }
                });
            });
        }
        $validado = $this->validate($reglas, [
            'required' => 'Completa este campo.',
            'in' => 'Selecciona una opción disponible.',
            'date_format' => 'Indica una fecha y hora válidas.',
            'string' => 'Escribe un texto válido.',
            'max' => 'Usa hasta :max caracteres.',
        ]);

        try {
            $servicio = ServicioTaller::query()->createOrFirst(['token' => $this->token], [
                ...$validado['datos'],
                'tecnico_asignado' => $opciones['tecnico_asignado'][$validado['tecnicoId']],
                'ingreso_id' => $this->ingreso?->id,
                'registrado_por' => Auth::id(),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            $servicioExistente = $this->ingreso?->servicio()->useWritePdo()->first();
            if ($servicioExistente === null) {
                throw $exception;
            }

            $this->mostrarHoja($servicioExistente, yaExistia: true);

            return;
        }

        $this->mostrarHoja($servicio);
    }

    private function mostrarHoja(ServicioTaller $servicio, bool $yaExistia = false): void
    {
        $this->servicioGuardado = $servicio;
        $this->servicioYaExistia = $yaExistia;
        $this->cerrarHoja();
        $this->resetPage();
    }

    public function render(ServiciosTallerTable $table, RegistrarIngresoTaller $registro): View
    {
        $filters = $this->only(self::FILTERS);
        $filterErrors = Validator::make($filters, ServiciosTallerTable::filterRules($filters), ServiciosTallerTable::FILTER_MESSAGES)->errors();
        $query = $table->query($filterErrors->isEmpty() ? [
            ...$filters, 'buscar' => $this->buscar, 'sortColumn' => $this->sortColumn, 'sortDirection' => $this->sortDirection,
        ] : []);
        if ($filterErrors->isNotEmpty()) {
            $query->whereRaw('1 = 0');
        }
        $servicios = $query->paginate(12);
        $opciones = $table->opcionesFiltros();

        $referencia = trim($this->buscarReferencia);
        $busquedaActiva = $this->token !== null && ! $this->tieneReferencia() && $referencia !== '';
        $ingresosEncontrados = $busquedaActiva
            ? IngresoTaller::query()->whereNotNull('folio')->doesntHave('servicio')->whereLike('folio', '%'.mb_substr($referencia, 0, 100).'%')
                ->latest('id')->limit(8)->get(['id', 'folio', 'departamento_nombre', 'tipo_equipo'])
            : collect();
        $equiposEncontrados = $busquedaActiva
            ? $registro->buscarInventario($referencia)->with(['tipoEquipo:id,nombre', 'marca:id,nombre', 'departamento:id,nombre'])
                ->limit(8)->get(['id', 'numero_inventario', 'tipo_equipo_id', 'marca_id', 'departamento_id', 'modelo'])
            : collect();

        $equipoVinculado = $this->equipoVinculado();
        $opcionesFormulario = $this->token !== null ? $this->opcionesFormulario() : [];
        $catalogosRapidos = self::CATALOGOS_RAPIDOS;
        $identificadoresEquipo = self::IDENTIFICADORES_EQUIPO;

        return view('livewire.taller.servicio.index', compact(
            'servicios', 'filters', 'filterErrors', 'opciones', 'ingresosEncontrados', 'equiposEncontrados',
            'equipoVinculado', 'opcionesFormulario', 'catalogosRapidos', 'identificadoresEquipo',
        ));
    }

    private function tieneReferencia(): bool
    {
        return $this->ingreso !== null || $this->equipoInventario !== [];
    }

    private function mensajeIdentificadorDuplicado(string $campo, string $valor): ?string
    {
        if (blank(trim($valor))) {
            return null;
        }

        $equipo = match ($campo) {
            'numero_inventario' => $this->registroEquipos->buscarNumeroInventario($valor),
            'numero_serie' => $this->registroEquipos->buscarNumeroSerie($valor),
        };
        $numeroInventario = $equipo->value('numero_inventario');

        return $numeroInventario === null
            ? null
            : "Este equipo ya existe. Selecciónalo en la búsqueda con el número de inventario {$numeroInventario}.";
    }

    private function validarCatalogoRapido(string $tipo): string
    {
        $campo = array_search($tipo, self::CATALOGOS_RAPIDOS, true);
        abort_if($campo === false, 422);
        abort_if($this->token === null || ($this->tieneReferencia() && $campo !== 'departamento'), 409);

        return $campo;
    }

    /** @return Builder<User> */
    private function tecnicosDisponibles(): Builder
    {
        return User::query()->where('activo', true)
            ->whereHas('roles', fn (Builder $query) => $query->whereIn('name', ['Administrador', 'Técnico']));
    }

    /** @return array<string, array<array-key, string>> */
    private function opcionesFormulario(): array
    {
        $departamentos = Departamento::query()->where('activo', true)->orderBy('nombre')->pluck('nombre', 'nombre')->all();
        $departamentoVinculado = $this->ingreso?->departamento_nombre ?? ($this->equipoInventario['departamento'] ?? null);
        if (filled($departamentoVinculado) && ! isset($departamentos[$departamentoVinculado])) {
            $departamentos[$departamentoVinculado] = $departamentoVinculado;
        }

        return [
            'departamento' => $departamentos,
            'tecnico_asignado' => $this->tecnicosDisponibles()->orderBy('name')->orderBy('id')->pluck('name', 'id')->all(),
            ...($this->tieneReferencia() ? [] : $this->opcionesEquipo()),
        ];
    }

    /** @return array{tipo_aparato: array<array-key, string>, marca: array<array-key, string>} */
    private function opcionesEquipo(): array
    {
        return [
            'tipo_aparato' => TipoEquipo::query()->where('activo', true)->orderBy('nombre')->pluck('nombre', 'nombre')->all(),
            'marca' => Marca::query()->where('activo', true)->orderBy('nombre')->pluck('nombre', 'nombre')->all(),
        ];
    }

    /** @return array<string, string|null> */
    private function equipoVinculado(): array
    {
        $ingreso = $this->ingreso;
        if ($ingreso === null) {
            return array_diff_key($this->equipoInventario, ['departamento' => true]);
        }

        return [
            'tipo_aparato' => $ingreso->tipo_equipo,
            'marca' => $ingreso->marca,
            'modelo' => $ingreso->modelo,
            'numero_inventario' => $ingreso->numero_inventario,
            'numero_serie' => $ingreso->numero_serie,
            'descripcion_equipo' => implode(' · ', array_filter([$ingreso->color, $ingreso->condicion_equipo, $ingreso->estado_fisico])),
        ];
    }
}
