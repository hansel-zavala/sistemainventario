<?php

namespace App\Livewire\Taller\Servicio;

use App\Livewire\NotificaOperaciones;
use App\Models\Departamento;
use App\Models\Equipo;
use App\Models\IngresoTaller;
use App\Models\Marca;
use App\Models\ServicioTaller;
use App\Models\TipoEquipo;
use App\Models\User;
use App\Services\Administracion\Auditorias\RegistrarAuditoria;
use App\Services\Administracion\Permisos\CatalogoPermisos;
use App\Services\Inventario\EquiposTecnologicos\RegistrarCatalogoEquipo;
use App\Services\Inventario\EquiposTecnologicos\RegistrarEquipo;
use App\Services\Taller\ConsecutivosTaller;
use App\Services\Taller\EncabezadosEmitidos;
use App\Services\Taller\Ingresos\RegistrarIngresoTaller;
use App\Services\Taller\Servicio\ServiciosTallerTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as Validador;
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

    private const FILTERS = ['departamento', 'tecnico', 'estado', 'desde', 'hasta'];

    private const IDENTIFICADORES_EQUIPO = ['numero_inventario', 'numero_serie'];

    private const FORMATO_FECHA = 'Y-m-d\TH:i';

    private const TECNICO_HISTORICO = 'guardado';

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
    public ?ServicioTaller $servicioEditando = null;

    #[Locked]
    public ?int $ingresoAtencionId = null;

    #[Locked]
    public ?string $versionEdicion = null;

    protected RegistrarEquipo $registroEquipos;

    public function boot(RegistrarEquipo $registroEquipos): void
    {
        Gate::authorize('taller.servicio.ver');
        Gate::authorize('acceder-taller');
        $this->registroEquipos = $registroEquipos;
    }

    public function mount(?IngresoTaller $ingresoAtencion = null): void
    {
        $this->visibleColumns = array_keys(ServiciosTallerTable::COLUMNS);
        if ($ingresoAtencion?->exists) {
            $this->ingresoAtencionId = $ingresoAtencion->id;
            $this->crearDesdeIngreso($ingresoAtencion->id);

            return;
        }

        $ingresoId = request()->integer('ingreso');
        if ($ingresoId > 0) {
            $this->crearDesdeIngreso($ingresoId);
        } elseif (request()->query('accion') === 'crear') {
            $this->nuevaHoja();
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
        Gate::authorize('taller.servicio.crear');
        $this->cerrarHoja();
        $this->reset('servicioGuardado');
        $this->token = (string) Str::uuid();
        $this->tecnicoId = (string) Auth::id();
    }

    public function editarHoja(int $servicioId): void
    {
        Gate::authorize('taller.servicio.editar');
        abort_if($this->ingresoAtencionId !== null, 403);
        $servicio = ServicioTaller::query()->findOrFail($servicioId);
        $this->cerrarHoja();
        $this->reset('servicioGuardado');
        $this->servicioEditando = $servicio;
        $this->versionEdicion = $this->version($servicio);
        $this->token = $servicio->token;
        $this->ingreso = $servicio->ingreso;
        $campos = array_diff(array_keys(ServicioTaller::CAMPOS_HISTORIAL), ['ingreso_id', 'registrado_por', 'tecnico_asignado', 'diagnostico_requerido']);
        $this->datos = $servicio->only($campos);
        $this->datos['entrega_en'] = $servicio->entrega_en->format(self::FORMATO_FECHA);
        $this->datos['recepcion_en'] = $servicio->recepcion_en?->format(self::FORMATO_FECHA);
        $tecnico = $this->tecnicosDisponibles()->where('name', $servicio->tecnico_asignado)->orderBy('id')->value('id');
        $this->tecnicoId = $tecnico === null ? self::TECNICO_HISTORICO : (string) $tecnico;
    }

    public function crearDesdeIngreso(int $ingresoId): void
    {
        Gate::authorize('taller.servicio.crear');
        $this->nuevaHoja();
        $this->seleccionarIngreso($ingresoId);
    }

    public function cerrarHoja(): void
    {
        $this->reset('token', 'ingreso', 'equipoInventario', 'buscarReferencia', 'datos', 'tecnicoId', 'servicioEditando', 'versionEdicion');
        $this->cerrarModalCatalogo();
        $this->resetValidation();
    }

    public function abrirModalCatalogo(string $tipo, string $grupo = 'datos'): void
    {
        Gate::authorize($this->servicioEditando === null ? 'taller.servicio.crear' : 'taller.servicio.editar');
        Gate::authorize(CatalogoPermisos::catalogoRapido($tipo));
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
        Gate::authorize($this->servicioEditando === null ? 'taller.servicio.crear' : 'taller.servicio.editar');
        Gate::authorize(CatalogoPermisos::catalogoRapido($this->tipoCatalogo));
        $tipo = $this->tipoCatalogo;
        $campo = $this->validarCatalogoRapido($tipo);
        $this->validarFormulario($catalogos->reglas($tipo, false), $catalogos->mensajes());

        $opcion = $catalogos->crear($tipo, $this->nuevoNombreCatalogo, $this->nuevaSiglaDepartamento, null, (int) Auth::id(), requiereCategoria: false);
        $this->datos[$campo] = $opcion->nombre;
        $this->resetValidation('datos.'.$campo);
        $this->cerrarModalCatalogo();
        $this->notificarCatalogo($tipo);
    }

    public function seleccionarIngreso(int $ingresoId): void
    {
        Gate::authorize('taller.servicio.crear');
        Gate::authorize('taller.ingresos.ver');
        abort_if($this->token === null || $this->servicioEditando !== null || $this->tieneReferencia(), 409);

        $ingreso = IngresoTaller::query()->whereNotNull('folio')->findOrFail($ingresoId);
        $this->autorizarIngresoDeAtencion($ingreso);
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
        abort_if($this->servicioEditando !== null || $this->ingresoAtencionId !== null, 409);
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
        Gate::authorize('taller.servicio.crear');
        Gate::authorize('inventario.equipos.ver');
        abort_if($this->token === null || $this->ingresoAtencionId !== null || $this->servicioEditando !== null || $this->tieneReferencia(), 409);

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

    public function guardar(EncabezadosEmitidos $encabezados, ConsecutivosTaller $consecutivos): void
    {
        Gate::authorize($this->servicioEditando === null ? 'taller.servicio.crear' : 'taller.servicio.editar');
        abort_if($this->token === null, 409);
        $this->autorizarIngresoDeAtencion($this->ingreso);
        $servicioExistente = $this->servicioEditando === null ? $this->ingreso?->servicio()->first() : null;
        if ($servicioExistente !== null) {
            $this->mostrarHoja($servicioExistente, yaExistia: true);

            return;
        }

        $this->datos = array_replace($this->datos, $this->equipoVinculado());
        $opciones = $this->opcionesFormulario();

        $reglas = [
            'datos.departamento' => ['required', 'string', 'max:255', Rule::in(array_keys($opciones['departamento']))],
            'datos.usuario' => ['required', 'string', 'max:255'],
            'datos.entrega_en' => ['required', 'date_format:'.self::FORMATO_FECHA],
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
            'datos.recepcion_en' => ['nullable', 'date_format:'.self::FORMATO_FECHA, 'after_or_equal:datos.entrega_en'],
        ];
        if (! $this->tieneReferencia()) {
            if (($this->datos['descripcion_equipo'] ?? null) !== $this->servicioEditando?->descripcion_equipo) {
                $reglas['datos.descripcion_equipo'][] = 'max:2000';
            }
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
        $validado = $this->validarFormulario($reglas, [
            'required' => 'Completa este campo.',
            'in' => 'Selecciona una opción disponible.',
            'date_format' => 'Indica una fecha y hora válidas.',
            'datos.recepcion_en.after_or_equal' => 'La recepción no puede ser anterior a la entrega.',
            'string' => 'Escribe un texto válido.',
            'max' => 'Usa hasta :max caracteres.',
        ]);

        $datos = array_map(static fn ($valor) => $valor === '' ? null : $valor, $validado['datos']);
        $datos['tecnico_asignado'] = $opciones['tecnico_asignado'][$validado['tecnicoId']];
        if ($this->servicioEditando !== null) {
            $this->guardarEdicion($this->servicioEditando->id, $datos);

            return;
        }

        try {
            $servicio = DB::transaction(function () use ($datos, $encabezados, $consecutivos): ServicioTaller {
                $servicio = ServicioTaller::query()->createOrFirst(['token' => $this->token], [
                    ...$datos,
                    'ingreso_id' => $this->ingreso?->id,
                    'registrado_por' => Auth::id(),
                ]);
                if ($servicio->wasRecentlyCreated) {
                    $servicio->consecutivo = $consecutivos->asignar(ConsecutivosTaller::SERVICIO, $servicio->id);
                    $servicio->encabezado_emitido_id = $encabezados->fijar();
                    $servicio->save();
                    RegistrarAuditoria::creacion($servicio->refresh(), array_keys(ServicioTaller::CAMPOS_HISTORIAL));
                }

                return $servicio;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $servicioExistente = $this->ingreso?->servicio()->useWritePdo()->first();
            if ($servicioExistente === null) {
                throw $exception;
            }

            $this->mostrarHoja($servicioExistente, yaExistia: true);

            return;
        }

        $this->mostrarHoja($servicio, yaExistia: ! $servicio->wasRecentlyCreated);
    }

    /** @param array<string, string|null> $datos */
    private function guardarEdicion(int $servicioId, array $datos): void
    {
        [$servicio, $cambio] = DB::transaction(function () use ($servicioId, $datos): array {
            $servicio = ServicioTaller::query()->lockForUpdate()->findOrFail($servicioId);
            $datos = array_filter(
                $datos,
                fn (?string $valor, string $campo): bool => $valor !== null || $servicio->getRawOriginal($campo) !== '',
                ARRAY_FILTER_USE_BOTH,
            );
            foreach (['entrega_en', 'recepcion_en'] as $campo) {
                if (array_key_exists($campo, $datos) && $datos[$campo] === $servicio->{$campo}?->format(self::FORMATO_FECHA)) {
                    unset($datos[$campo]);
                }
            }

            $servicio->fill($datos);
            if ($servicio->recepcion_en?->lt($servicio->entrega_en)) {
                throw ValidationException::withMessages(['datos.recepcion_en' => 'La recepción no puede ser anterior a la entrega.']);
            }
            if ($servicio->isDirty() && $this->versionEdicion !== $this->version($servicio)) {
                throw ValidationException::withMessages(['servicio' => 'La hoja cambió mientras la editabas. Vuelve a abrirla para revisar los datos actuales.']);
            }

            $cambio = RegistrarAuditoria::guardarActualizacion($servicio, array_keys(ServicioTaller::CAMPOS_HISTORIAL));

            return [$servicio, $cambio];
        }, 3);

        $this->mostrarHoja($servicio, editado: $cambio);
    }

    private function version(ServicioTaller $servicio): string
    {
        return hash('sha256', json_encode($servicio->getRawOriginal(), JSON_THROW_ON_ERROR));
    }

    private function mostrarHoja(ServicioTaller $servicio, bool $yaExistia = false, ?bool $editado = null): void
    {
        $mensaje = match (true) {
            $yaExistia => 'La hoja '.$servicio->folio().' ya estaba registrada.',
            $editado === false => 'La hoja '.$servicio->folio().' sigue sin cambios.',
            $editado === true => 'Cambios guardados en la hoja '.$servicio->folio().'.',
            default => 'Hoja '.$servicio->folio().' registrada.',
        };
        $this->notificarResultado('Hoja de servicio', $mensaje, $yaExistia || $editado === false ? 'info' : 'success', $this->ingresoAtencionId !== null);

        if ($this->ingresoAtencionId !== null) {
            $this->redirectRoute('taller.atencion.ver', ['ingreso' => $this->ingresoAtencionId, 'etapa' => 'servicio']);

            return;
        }

        $this->servicioGuardado = $servicio;
        $this->cerrarHoja();
        $this->resetPage();
    }

    public function render(ServiciosTallerTable $table, RegistrarIngresoTaller $registro): View
    {
        $equipoVinculado = $this->equipoVinculado();
        $opcionesFormulario = $this->token !== null ? $this->opcionesFormulario() : [];
        $catalogosRapidos = self::CATALOGOS_RAPIDOS;
        $identificadoresEquipo = self::IDENTIFICADORES_EQUIPO;

        if ($this->ingresoAtencionId !== null) {
            return view('livewire.taller.servicio.atencion', compact(
                'equipoVinculado', 'opcionesFormulario', 'catalogosRapidos', 'identificadoresEquipo',
            ));
        }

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
        $busquedaActiva = $this->token !== null && $this->servicioEditando === null && ! $this->tieneReferencia() && $referencia !== '';
        $ingresosEncontrados = $busquedaActiva && Gate::allows('taller.ingresos.ver')
            ? IngresoTaller::query()->whereNotNull('folio')->doesntHave('servicio')->whereLike('folio', '%'.mb_substr($referencia, 0, 100).'%')
                ->latest('id')->limit(8)->get(['id', 'folio', 'departamento_nombre', 'tipo_equipo'])
            : collect();
        $equiposEncontrados = $busquedaActiva && Gate::allows('inventario.equipos.ver')
            ? $registro->buscarInventario($referencia)->with(['tipoEquipo:id,nombre', 'marca:id,nombre', 'departamento:id,nombre'])
                ->limit(8)->get(['id', 'numero_inventario', 'tipo_equipo_id', 'marca_id', 'departamento_id', 'modelo'])
            : collect();

        return view('livewire.taller.servicio.index', compact(
            'servicios', 'filters', 'filterErrors', 'opciones', 'ingresosEncontrados', 'equiposEncontrados',
            'equipoVinculado', 'opcionesFormulario', 'catalogosRapidos', 'identificadoresEquipo',
        ));
    }

    private function autorizarIngresoDeAtencion(?IngresoTaller $ingreso): void
    {
        if ($this->ingresoAtencionId !== null) {
            abort_unless($ingreso?->id === $this->ingresoAtencionId && $ingreso->emitido() && $ingreso->firmado(), 403);
        }
    }

    private function tieneReferencia(): bool
    {
        return $this->ingreso !== null || $this->equipoInventario !== [];
    }

    private function mensajeIdentificadorDuplicado(string $campo, string $valor): ?string
    {
        if (blank(trim($valor)) || $valor === $this->servicioEditando?->{$campo}) {
            return null;
        }

        $equipo = match ($campo) {
            'numero_inventario' => $this->registroEquipos->buscarNumeroInventario($valor),
            'numero_serie' => $this->registroEquipos->buscarNumeroSerie($valor),
        };
        $numeroInventario = $equipo->value('numero_inventario');

        if ($numeroInventario === null) {
            return null;
        }

        return $this->servicioEditando === null
            ? "Este equipo ya existe. Selecciónalo en la búsqueda con el número de inventario {$numeroInventario}."
            : "Este identificador corresponde al equipo de inventario {$numeroInventario}.";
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
        return User::disponiblesParaTaller();
    }

    /** @return array<string, array<array-key, string>> */
    private function opcionesFormulario(): array
    {
        $departamentos = Departamento::query()->where('activo', true)->orderBy('nombre')->pluck('nombre', 'nombre')->all();
        $departamentoVinculado = $this->ingreso?->departamento_nombre ?? ($this->equipoInventario['departamento'] ?? null);
        if (filled($departamentoVinculado) && ! isset($departamentos[$departamentoVinculado])) {
            $departamentos[$departamentoVinculado] = $departamentoVinculado;
        }
        $tecnicos = $this->tecnicosDisponibles()->orderBy('name')->orderBy('id')->pluck('name', 'id')->all();
        if ($this->servicioEditando !== null) {
            $departamentoGuardado = $this->servicioEditando->departamento;
            $departamentos[$departamentoGuardado] ??= $departamentoGuardado;
            if (! in_array($this->servicioEditando->tecnico_asignado, $tecnicos, true)) {
                $tecnicos[self::TECNICO_HISTORICO] = $this->servicioEditando->tecnico_asignado;
            }
        }

        return [
            'departamento' => $departamentos,
            'tecnico_asignado' => $tecnicos,
            ...($this->tieneReferencia() ? [] : $this->opcionesEquipo()),
        ];
    }

    /** @return array{tipo_aparato: array<array-key, string>, marca: array<array-key, string>} */
    private function opcionesEquipo(): array
    {
        $opciones = [
            'tipo_aparato' => TipoEquipo::query()->where('activo', true)->orderBy('nombre')->pluck('nombre', 'nombre')->all(),
            'marca' => Marca::query()->where('activo', true)->orderBy('nombre')->pluck('nombre', 'nombre')->all(),
        ];
        foreach ($opciones as $campo => $valores) {
            $guardado = $this->servicioEditando?->{$campo};
            if (filled($guardado) && ! isset($valores[$guardado])) {
                $opciones[$campo][$guardado] = $guardado;
            }
        }

        return $opciones;
    }

    /** @return array<string, string|null> */
    private function equipoVinculado(): array
    {
        $ingreso = $this->ingreso;
        if ($ingreso === null) {
            return array_diff_key($this->equipoInventario, ['departamento' => true]);
        }

        if ($this->servicioEditando !== null) {
            return $this->servicioEditando->only(ServicioTaller::CAMPOS_EQUIPO);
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
