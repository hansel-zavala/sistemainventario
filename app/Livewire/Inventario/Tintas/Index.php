<?php

namespace App\Livewire\Inventario\Tintas;

use App\Livewire\NotificaOperaciones;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\Tinta;
use App\Services\Administracion\Auditorias\RegistrarAuditoria;
use App\Services\Administracion\Permisos\CatalogoPermisos;
use App\Services\Compartido\ConfirmarCambioEstado;
use App\Services\Inventario\RegistrarAperturaInventario;
use App\Services\Inventario\Tintas\TintasTable;
use App\Services\Movimientos\HistorialMovimientosTable;
use App\Services\Movimientos\MovimientosTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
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

    public string $desde = '';

    public string $hasta = '';

    public function boot(): void
    {
        Gate::authorize('inventario.tintas.ver');
    }

    public function updatedDesde(): void
    {
        $this->resetPage();
    }

    public function updatedHasta(): void
    {
        $this->resetPage();
    }

    public function removeDateFilter(string $filter): void
    {
        abort_unless(in_array($filter, ['desde', 'hasta'], true), 422);

        $this->reset($filter);
        $this->resetPage();
    }

    public const COLUMNS = TintasTable::COLUMNS;

    private const STANDARD_COLORS = ['Negro', 'Cian', 'Magenta', 'Amarillo'];

    private const PRINTING_CATEGORY = 'Equipos de impresión';

    public array $visibleColumns = ['nombre', 'color', 'presentacion', 'existencia', 'activo'];

    public string $sortColumn = '';

    public string $sortDirection = '';

    public function setVisibleColumns(array $columns): void
    {
        $columns = array_values(array_intersect(array_keys(self::COLUMNS), array_filter($columns, 'is_string')));
        if ($columns !== []) {
            $this->visibleColumns = $columns;
        }
    }

    public function toggleColumn(string $column): void
    {
        abort_unless(array_key_exists($column, self::COLUMNS), 422);
        $this->setVisibleColumns(in_array($column, $this->visibleColumns, true)
            ? array_diff($this->visibleColumns, [$column])
            : [...$this->visibleColumns, $column]);
    }

    public function sortBy(string $column): void
    {
        abort_unless(array_key_exists($column, self::COLUMNS), 422);
        if ($this->sortColumn !== $column) {
            $this->sortColumn = $column;
            $this->sortDirection = 'asc';
        } elseif ($this->sortDirection === 'asc') {
            $this->sortDirection = 'desc';
        } else {
            $this->sortColumn = '';
            $this->sortDirection = '';
        }
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('desde', 'hasta');
        $this->reset('buscar', 'filtroColor', 'filtroEstado');
        $this->resetPage();
    }

    public function removeFilter(string $filter): void
    {
        abort_unless(in_array($filter, ['filtroColor', 'filtroEstado'], true), 422);

        $this->reset($filter);
        $this->resetPage();
    }

    #[Locked]
    public ?int $tintaDetalleId = null;

    public string $buscar = '';

    public string $filtroColor = '';

    public string $filtroEstado = '';

    #[Locked]
    public bool $mostrarModal = false;

    #[Locked]
    public bool $mostrarModalCatalogo = false;

    public string $nuevoNombreCatalogo = '';

    #[Locked]
    public ?int $tintaId = null;

    public string $nombre = '';

    public string $marcaId = '';

    public string $color = '';

    public string $presentacion = '';

    public string $botellasCompletas = '0';

    public string $porcentajeBotellaAbierta = '0';

    public string $stockMinimoBotellas = '1';

    public string $observaciones = '';

    public bool $activoTinta = true;

    public function updatingBuscar(): void
    {
        $this->resetPage();
    }

    public function updatingFiltroColor(): void
    {
        $this->resetPage();
    }

    public function updatingFiltroEstado(): void
    {
        $this->resetPage();
    }

    public function crearTinta(): void
    {
        Gate::authorize('inventario.tintas.crear');
        $this->cerrarDetalle();
        $this->resetFormulario();

        $this->mostrarModal = true;
    }

    public function editarTinta(int $id): void
    {
        Gate::authorize('inventario.tintas.editar');
        $tinta = Tinta::findOrFail($id);
        $this->cerrarDetalle();

        $this->tintaId = $tinta->id;
        $this->nombre = $tinta->nombre;

        $this->marcaId = $tinta->marca_id
            ? (string) $tinta->marca_id
            : '';

        $this->color = $tinta->color;

        $this->presentacion =
            $tinta->presentacion ?? '';

        $this->botellasCompletas =
            (string) $tinta->botellas_completas;

        $this->porcentajeBotellaAbierta =
            (string) $tinta->porcentaje_botella_abierta;

        $this->stockMinimoBotellas =
            (string) $tinta->stock_minimo_botellas;

        $this->observaciones =
            $tinta->observaciones ?? '';

        $this->activoTinta =
            $tinta->activo;

        $this->resetValidation();

        $this->mostrarModal = true;
    }

    public function cerrarModal(): void
    {
        $this->mostrarModal = false;
        $this->cerrarModalCatalogo();

        $this->resetValidation();

        $this->resetFormulario();
    }

    public function abrirModalCatalogo(): void
    {
        Gate::authorize($this->tintaId === null ? 'inventario.tintas.crear' : 'inventario.tintas.editar');
        Gate::authorize(CatalogoPermisos::catalogoRapido('marca'));
        abort_unless(Auth::user()?->activo && $this->mostrarModal, 403);

        $this->reset('nuevoNombreCatalogo');
        $this->resetValidation('nuevoNombreCatalogo');
        $this->mostrarModalCatalogo = true;
    }

    public function cerrarModalCatalogo(): void
    {
        $this->reset('mostrarModalCatalogo', 'nuevoNombreCatalogo');
        $this->resetValidation('nuevoNombreCatalogo');
    }

    public function guardarCatalogoRapido(): void
    {
        Gate::authorize($this->tintaId === null ? 'inventario.tintas.crear' : 'inventario.tintas.editar');
        Gate::authorize(CatalogoPermisos::catalogoRapido('marca'));
        abort_unless(Auth::user()?->activo && $this->mostrarModal && $this->mostrarModalCatalogo, 403);

        $this->nuevoNombreCatalogo = trim($this->nuevoNombreCatalogo);
        $this->validarFormulario(['nuevoNombreCatalogo' => ['required', 'string', 'max:100']], [], ['nuevoNombreCatalogo' => 'nombre de la marca']);
        $nombre = $this->nuevoNombreCatalogo;
        $mensajeDuplicado = 'Ya existe una marca con este nombre.';

        try {
            $marca = DB::transaction(function () use ($nombre, $mensajeDuplicado): Marca {
                $categoria = $this->categoriaImpresionActiva(bloquear: true) ?? throw ValidationException::withMessages([
                    'nuevoNombreCatalogo' => 'Habilita la categoría Equipos de impresión en Catálogos → Categorías para crear una marca.',
                ]);

                if (Marca::query()->whereRaw('LOWER(TRIM(nombre)) = ?', [mb_strtolower($nombre)])->exists()) {
                    throw ValidationException::withMessages(['nuevoNombreCatalogo' => $mensajeDuplicado]);
                }

                $marca = Marca::create(['nombre' => $nombre, 'activo' => true, 'creado_por' => Auth::id()]);
                $marca->categorias()->attach($categoria->id);
                RegistrarAuditoria::creacion($marca, ['nombre', 'activo']);

                return $marca;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['nuevoNombreCatalogo' => $mensajeDuplicado]);
        }

        $this->marcaId = (string) $marca->id;
        $this->resetValidation('marcaId');
        $this->cerrarModalCatalogo();
        $this->notificarCatalogo('marca');
    }

    private function categoriaImpresionActiva(bool $bloquear = false): ?Categoria
    {
        $consulta = Categoria::query()
            ->where('nombre', self::PRINTING_CATEGORY)
            ->where('aplica_a', 'equipo')
            ->where('activo', true);

        if ($bloquear) {
            $consulta->sharedLock();
        }

        return $consulta->first(['id']);
    }

    private function marcaImpresionDisponible(int $marcaId): bool
    {
        $categoria = $this->categoriaImpresionActiva(bloquear: true);
        if ($categoria === null) {
            return false;
        }

        $marca = Marca::query()->whereKey($marcaId)->where('activo', true)->sharedLock()->first(['id']);

        return $marca !== null
            && $marca->categorias()->whereKey($categoria->id)->sharedLock()->first(['categorias.id']) !== null;
    }

    private function resetFormulario(): void
    {
        $this->tintaId = null;
        $this->nombre = '';
        $this->marcaId = '';
        $this->color = '';
        $this->presentacion = '';
        $this->botellasCompletas = '0';
        $this->porcentajeBotellaAbierta = '0';
        $this->stockMinimoBotellas = '1';
        $this->observaciones = '';
        $this->activoTinta = true;
    }

    protected function rules(): array
    {
        return [
            'nombre' => [
                'required',
                'string',
                'max:150',
            ],

            'marcaId' => [
                'nullable',
                'integer',
            ],

            'color' => [
                'required',
                'string',
                'max:50',
            ],

            'presentacion' => [
                'nullable',
                'string',
                'max:100',
            ],

            'botellasCompletas' => [
                'required',
                'integer',
                'min:0',
            ],

            'porcentajeBotellaAbierta' => [
                'required',
                'numeric',
                'min:0',
                'max:99.99',
            ],

            'stockMinimoBotellas' => [
                'required',
                'numeric',
                'min:0',
            ],

            'observaciones' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'activoTinta' => [
                'boolean',
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'nombre.required' => 'El nombre o referencia de la tinta es obligatorio.',

            'marcaId.integer' => 'La marca seleccionada no es válida.',

            'color.required' => 'El color de la tinta es obligatorio.',

            'botellasCompletas.required' => 'Debe indicar la cantidad de botellas completas.',

            'botellasCompletas.integer' => 'Las botellas completas deben registrarse con un número entero.',

            'botellasCompletas.min' => 'La cantidad de botellas no puede ser negativa.',

            'porcentajeBotellaAbierta.required' => 'Debe indicar el porcentaje restante de la botella abierta.',

            'porcentajeBotellaAbierta.numeric' => 'El porcentaje de la botella abierta debe ser un número.',

            'porcentajeBotellaAbierta.min' => 'El porcentaje no puede ser negativo.',

            'porcentajeBotellaAbierta.max' => 'La botella abierta debe tener un valor menor de 100 %.',

            'stockMinimoBotellas.required' => 'Debe indicar el stock mínimo.',

            'stockMinimoBotellas.numeric' => 'El stock mínimo debe ser un número.',

            'stockMinimoBotellas.min' => 'El stock mínimo no puede ser negativo.',

            'observaciones.max' => 'Las observaciones no pueden superar los 2000 caracteres.',
        ];
    }

    /** @return list<string> */
    private function colorOptions(?string $savedColor): array
    {
        if ($savedColor !== null && ! in_array($savedColor, self::STANDARD_COLORS, true)) {
            return [...self::STANDARD_COLORS, $savedColor];
        }

        return self::STANDARD_COLORS;
    }

    public function guardarTinta(): void
    {
        Gate::authorize($this->tintaId === null ? 'inventario.tintas.crear' : 'inventario.tintas.editar');
        if ($this->tintaId === null && ! $this->activoTinta) {
            Gate::authorize('inventario.tintas.desactivar');
        }
        $this->validarFormulario();

        $esCreacion = $this->tintaId === null;

        $nombre = trim($this->nombre);
        $color = $this->color;

        $marcaId = $this->marcaId !== ''
            ? (int) $this->marcaId
            : null;

        $botellasIniciales = (int) $this->botellasCompletas;

        $porcentajeInicial = (float) $this->porcentajeBotellaAbierta;

        $stockMinimo = (float) $this->stockMinimoBotellas;

        DB::transaction(function () use (
            $esCreacion,
            $nombre,
            $color,
            $marcaId,
            $botellasIniciales,
            $porcentajeInicial,
            $stockMinimo
        ) {

            /* Obtener y bloquear la tinta cuando estamos editando */

            $tinta = null;

            if (! $esCreacion) {

                $tinta = Tinta::query()
                    ->whereKey($this->tintaId)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            if (! in_array($color, $this->colorOptions($tinta?->color), true)) {
                throw ValidationException::withMessages([
                    'color' => 'Seleccione un color de la lista.',
                ]);
            }

            if ($marcaId !== null && $marcaId !== $tinta?->marca_id && ! $this->marcaImpresionDisponible($marcaId)) {
                throw ValidationException::withMessages([
                    'marcaId' => 'Seleccione una marca activa vinculada a Equipos de impresión.',
                ]);
            }

            /* Validar que no exista una tinta duplicada */

            $duplicada = Tinta::query()
                ->whereRaw(
                    'LOWER(TRIM(nombre)) = ?',
                    [mb_strtolower($nombre)]
                )
                ->whereRaw(
                    'LOWER(TRIM(color)) = ?',
                    [mb_strtolower(trim($color))]
                )
                ->when(
                    $marcaId !== null,
                    fn ($query) => $query->where(
                        'marca_id',
                        $marcaId
                    ),
                    fn ($query) => $query->whereNull(
                        'marca_id'
                    )
                )
                ->when(
                    ! $esCreacion,
                    fn ($query) => $query->where(
                        'id',
                        '!=',
                        $this->tintaId
                    )
                )
                ->exists();

            if ($duplicada) {

                throw ValidationException::withMessages([
                    'nombre' => 'Ya existe una tinta con esta referencia, marca y color.',
                ]);
            }

            /* Preparar datos generales */

            /* No incluimos las existencias de tinta porque al editar deben conservarse. */

            $datos = [
                'nombre' => $nombre,

                'marca_id' => $marcaId,

                'color' => $color,

                'presentacion' => trim($this->presentacion) !== ''
                    ? trim($this->presentacion)
                    : null,

                'stock_minimo_botellas' => $stockMinimo,

                'observaciones' => trim($this->observaciones) !== ''
                    ? trim($this->observaciones)
                    : null,

                'activo' => $this->activoTinta,
            ];

            /* Crear una nueva tinta */

            if ($esCreacion) {

                $datos['botellas_completas'] = $botellasIniciales;
                $datos['porcentaje_botella_abierta'] = $porcentajeInicial;
                $datos['creado_por'] = Auth::id();

                $tinta = Tinta::create($datos);

                $existenciaEquivalente = $botellasIniciales
                    + ($porcentajeInicial / 100);

                RegistrarAperturaInventario::registrar(
                    'tinta',
                    $tinta->id,
                    $existenciaEquivalente,
                    'Apertura inicial de tinta: '
                        .$tinta->nombre
                        .' | Color: '.$tinta->color
                        .' | Botellas completas: '.$botellasIniciales
                        .' | Porcentaje de botella abierta: '
                        .number_format($porcentajeInicial, 2, '.', '')
                        .'%'
                );

                RegistrarAuditoria::creacion($tinta, [
                    'nombre',
                    'marca_id',
                    'color',
                    'presentacion',
                    'botellas_completas',
                    'porcentaje_botella_abierta',
                    'stock_minimo_botellas',
                    'observaciones',
                    'activo',
                ]);
            } else {
                if ((bool) $tinta->activo !== (bool) $datos['activo']) {
                    Gate::authorize($datos['activo'] ? 'inventario.tintas.activar' : 'inventario.tintas.desactivar');
                }
                $tinta->fill($datos);

                RegistrarAuditoria::guardarActualizacion($tinta);
            }
        }, 3);

        $this->notificarExito(
            $esCreacion ? 'Registro creado' : 'Cambios guardados',
            $esCreacion ? 'Tinta registrada correctamente.' : 'Tinta actualizada correctamente.'
        );

        $this->cerrarModal();
        $this->resetPage();
    }

    public function cambiarEstado(int $id, bool $activoEsperado): void
    {
        $this->resetValidation('estadoRegistro');
        $nuevoEstado = DB::transaction(function () use ($id, $activoEsperado) {

            /* Obtener y bloquear la tinta */

            $tinta = Tinta::query()
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            $estadoAnterior = (bool) $tinta->activo;
            ConfirmarCambioEstado::verificar('inventario.tintas', $estadoAnterior, $activoEsperado);

            $nuevoEstado = ! $estadoAnterior;

            /* Actualizar estado */

            $tinta->update([
                'activo' => $nuevoEstado,
            ]);

            /* Registrar auditoría de estado */

            RegistrarAuditoria::cambioEstado(
                $tinta,
                $estadoAnterior,
                $nuevoEstado
            );

            return $nuevoEstado;
        }, 3);

        $this->notificarExito(
            'Estado actualizado',
            $nuevoEstado ? 'Tinta activada correctamente.' : 'Tinta desactivada correctamente.'
        );
    }

    public function verTinta(int $id): void
    {
        Gate::authorize('inventario.tintas.detalle');
        abort_unless(Auth::user()?->activo, 403);

        $this->tintaDetalleId = Tinta::query()->findOrFail($id, ['id'])->id;
        $this->resetPage('movimientosTinta');
    }

    public function cerrarDetalle(): void
    {
        $this->tintaDetalleId = null;
        $this->resetPage('movimientosTinta');
    }

    public function render(TintasTable $table, HistorialMovimientosTable $historial): View
    {
        if ($this->mostrarModal) {
            Gate::authorize($this->tintaId === null ? 'inventario.tintas.crear' : 'inventario.tintas.editar');
        }

        $dateRange = ['desde' => $this->desde, 'hasta' => $this->hasta];
        $dateErrors = Validator::make($dateRange, [
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', ...($this->desde !== '' ? ['after_or_equal:desde'] : [])],
        ], MovimientosTable::FILTER_MESSAGES)->errors();
        $queryDates = $dateErrors->isEmpty() ? $dateRange : [];

        $tintas = $table->query([
            ...$queryDates,
            'buscar' => $this->buscar,
            'filtroColor' => $this->filtroColor,
            'filtroEstado' => $this->filtroEstado,
            'sortColumn' => $this->sortColumn,
            'sortDirection' => $this->sortDirection,
        ])->when($dateErrors->isNotEmpty(), fn ($query) => $query->whereRaw('1 = 0'))->paginate(10);

        $registro = $this->mostrarModal && $this->tintaId !== null
            ? Tinta::query()->find($this->tintaId, ['id', 'color', 'marca_id'])
            : null;
        $categoriaImpresion = $this->mostrarModal ? $this->categoriaImpresionActiva() : null;
        $marcas = $this->mostrarModal
            ? Marca::query()
                ->where(fn (Builder $query): Builder => $query->where('activo', true)
                    ->whereHas('categorias', fn (Builder $query): Builder => $query->whereKey($categoriaImpresion?->id ?? [])))
                ->when($registro?->marca_id !== null, fn (Builder $query): Builder => $query->orWhereKey($registro->marca_id))
                ->orderBy('nombre')
                ->get()
            : collect();

        $colores = Tinta::query()
            ->select('color')
            ->distinct()
            ->orderBy('color')
            ->pluck('color');

        $tintaDetalle = null;
        $movimientosTinta = null;
        if ($this->tintaDetalleId !== null) {
            Gate::authorize('inventario.tintas.detalle');
            abort_unless(Auth::user()?->activo, 403);

            $tintaDetalle = $table->query([])->with('creador:id,name')->find($this->tintaDetalleId);
            if ($tintaDetalle !== null && Gate::allows('inventario.tintas.historial')) {
                $movimientosTinta = $historial->inkTimeline($tintaDetalle->id);
            }
        }

        $colorOptions = $this->colorOptions($registro?->color);

        return view(
            'livewire.inventario.tintas.index',
            compact(
                'tintas',
                'dateErrors',
                'marcas',
                'categoriaImpresion',
                'colores',
                'colorOptions',
                'tintaDetalle',
                'movimientosTinta',
            )
        );
    }
}
