<?php

namespace App\Livewire\Inventario\Tintas\Recargas;

use App\Livewire\NotificaOperaciones;
use App\Models\Equipo;
use App\Models\RecargaTinta;
use App\Models\RecargaTintaDetalle;
use App\Models\Tinta;
use App\Models\User;
use App\Services\Inventario\CantidadInventario;
use App\Services\Inventario\Tintas\RecargasTable;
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

    private const FILTERS = ['filtroEquipo', 'filtroColor', 'filtroUsuario', 'desde', 'hasta', 'orden'];

    public string $filtroEquipo = '';

    public string $filtroColor = '';

    public string $filtroUsuario = '';

    public string $desde = '';

    public string $hasta = '';

    public string $orden = MovimientosTable::DEFAULT_ORDER;

    public string $buscar = '';

    #[Locked]
    public bool $mostrarModal = false;

    public string $equipoId = '';

    public string $observaciones = '';

    public array $detalles = [];

    public function boot(): void
    {
        Gate::authorize('inventario.recargas.ver');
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
            $this->nuevaRecarga();
        }
    }

    public function nuevaRecarga(): void
    {
        Gate::authorize('inventario.recargas.registrar');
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
        $this->equipoId = '';
        $this->observaciones = '';
        $this->detalles = [];
    }

    public function agregarDetalle(): void
    {
        Gate::authorize('inventario.recargas.registrar');
        $this->detalles[] = [
            'tinta_id' => '',
            'porcentaje_antes' => '0',
            'porcentaje_agregado' => '0',
        ];
    }

    public function eliminarDetalle(int $indice): void
    {
        Gate::authorize('inventario.recargas.registrar');
        if (count($this->detalles) <= 1) {
            return;
        }

        unset($this->detalles[$indice]);

        $this->detalles = array_values(
            $this->detalles
        );

        $this->resetValidation();
    }

    protected function rules(): array
    {
        return [
            'equipoId' => [
                'required',
                'integer',
                'exists:equipos,id',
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

            'detalles.*.tinta_id' => [
                'required',
                'integer',
                'distinct',
                'exists:tintas,id',
            ],

            'detalles.*.porcentaje_antes' => [
                'required',
                'numeric',
                'decimal:0,2',
                'min:0',
                'max:100',
            ],

            'detalles.*.porcentaje_agregado' => [
                'required',
                'numeric',
                'decimal:0,2',
                'gt:0',
                'max:100',
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'equipoId.required' => 'Debe seleccionar una impresora.',

            'equipoId.exists' => 'La impresora seleccionada no es válida.',

            'observaciones.max' => 'Las observaciones no pueden superar los 2000 caracteres.',

            'detalles.required' => 'Debe registrar al menos un color de tinta.',

            'detalles.min' => 'Debe registrar al menos un color de tinta.',

            'detalles.*.tinta_id.required' => 'Debe seleccionar una tinta.',

            'detalles.*.tinta_id.distinct' => 'No puede seleccionar la misma tinta más de una vez.',

            'detalles.*.tinta_id.exists' => 'La tinta seleccionada no es válida.',

            'detalles.*.porcentaje_antes.required' => 'Debe indicar el nivel antes de la recarga.',
            'detalles.*.porcentaje_antes.decimal' => 'El porcentaje admite hasta dos decimales.',
            'detalles.*.porcentaje_agregado.decimal' => 'El porcentaje admite hasta dos decimales.',

            'detalles.*.porcentaje_antes.numeric' => 'El nivel anterior debe ser un número.',

            'detalles.*.porcentaje_antes.min' => 'El nivel anterior no puede ser negativo.',

            'detalles.*.porcentaje_antes.max' => 'El nivel anterior no puede superar 100 %.',

            'detalles.*.porcentaje_agregado.required' => 'Debe indicar cuánto porcentaje se agregó.',

            'detalles.*.porcentaje_agregado.numeric' => 'El porcentaje agregado debe ser un número.',

            'detalles.*.porcentaje_agregado.gt' => 'El porcentaje agregado debe ser mayor que cero.',

            'detalles.*.porcentaje_agregado.max' => 'El porcentaje agregado no puede superar 100 %.',
        ];
    }

    public function guardarRecarga(): void
    {
        Gate::authorize('inventario.recargas.registrar');
        $datos = $this->validarFormulario();

        DB::transaction(function () use ($datos): void {
            $impresora = Equipo::query()->whereKey((int) $datos['equipoId'])->where('activo', true)
                ->whereHas('tipoEquipo', fn ($query) => $query->where('nombre', 'like', '%impresora%'))
                ->sharedLock()->first(['id']);
            if (! $impresora) {
                throw ValidationException::withMessages(['equipoId' => 'Seleccione una impresora activa.']);
            }

            $tintas = Tinta::query()->whereKey(array_column($datos['detalles'], 'tinta_id'))
                ->where('activo', true)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $recarga = RecargaTinta::create([
                'equipo_id' => $impresora->id,
                'observaciones' => trim($this->observaciones) !== '' ? trim($this->observaciones) : null,
                'realizado_por' => Auth::id(),
            ]);

            foreach ($datos['detalles'] as $indice => $detalle) {
                $tinta = $tintas->get((int) $detalle['tinta_id']);
                if (! $tinta) {
                    throw ValidationException::withMessages(["detalles.$indice.tinta_id" => 'La tinta seleccionada no está disponible.']);
                }

                $antes = CantidadInventario::centesimas($detalle['porcentaje_antes']);
                $agregado = CantidadInventario::centesimas($detalle['porcentaje_agregado']);
                $despues = $antes + $agregado;
                $campo = "detalles.$indice.porcentaje_agregado";
                if ($despues > 10000) {
                    throw ValidationException::withMessages([$campo => 'El nivel final no puede superar 100 %.']);
                }

                $restante = $tinta->botellas_completas * 10000
                    + CantidadInventario::centesimas($tinta->porcentaje_botella_abierta) - $agregado;
                if ($restante < 0) {
                    throw ValidationException::withMessages([$campo => 'No hay suficiente tinta disponible para realizar esta recarga.']);
                }

                RecargaTintaDetalle::create([
                    'recarga_tinta_id' => $recarga->id,
                    'tinta_id' => $tinta->id,
                    'porcentaje_antes' => CantidadInventario::decimal($antes),
                    'porcentaje_agregado' => CantidadInventario::decimal($agregado),
                    'porcentaje_despues' => CantidadInventario::decimal($despues),
                ]);
                $tinta->update([
                    'botellas_completas' => intdiv($restante, 10000),
                    'porcentaje_botella_abierta' => CantidadInventario::decimal($restante % 10000),
                ]);
            }
        }, 3);

        $this->notificarExito(
            'Recarga registrada',
            'Recarga de tinta registrada correctamente.'
        );

        $this->cerrarModal();

        $this->resetPage();
    }

    public function render(RecargasTable $table): View
    {
        if ($this->mostrarModal) {
            Gate::authorize('inventario.recargas.registrar');
        }

        $filters = [
            'filtroEquipo' => $this->filtroEquipo, 'filtroColor' => $this->filtroColor,
            'filtroUsuario' => $this->filtroUsuario, 'desde' => $this->desde, 'hasta' => $this->hasta, 'orden' => $this->orden,
        ];
        $criteria = [...$filters, 'buscar' => $this->buscar];
        $filterErrors = Validator::make($criteria, RecargasTable::filterRules($criteria), [
            ...MovimientosTable::FILTER_MESSAGES,
            'filtroEquipo.integer' => 'Seleccione una impresora válida.',
            'filtroEquipo.exists' => 'Seleccione una impresora válida.',
            'filtroUsuario.integer' => 'Seleccione un técnico válido.',
            'filtroUsuario.exists' => 'Seleccione un técnico válido.',
        ])->errors();
        $query = $table->query($filterErrors->isEmpty() ? $criteria : []);
        if ($filterErrors->isNotEmpty()) {
            $query->whereRaw('1 = 0');
        }
        $recargas = $query->paginate(10);
        $printerOptions = Equipo::query()->whereIn('id', RecargaTinta::query()->select('equipo_id'))->with('marca')->orderBy('numero_inventario')->orderBy('id')->get()
            ->mapWithKeys(fn (Equipo $printer): array => [$printer->id => trim(($printer->numero_inventario ?? $printer->numero_serie ?? '#'.$printer->id).' — '.($printer->marca?->nombre ?? '').' '.$printer->modelo)])->all();
        $colorOptions = Tinta::query()->whereIn('id', RecargaTintaDetalle::query()->select('tinta_id'))->distinct()->orderBy('color')->pluck('color', 'color')->all();
        $userOptions = User::query()->orderBy('name')->orderBy('id')->pluck('name', 'id')->all();

        /*
        |--------------------------------------------------------------------------
        | Solamente impresoras
        |--------------------------------------------------------------------------
        */

        $equipos = Equipo::query()
            ->where('activo', true)
            ->whereHas(
                'tipoEquipo',
                function ($query) {

                    $query->where(
                        'nombre',
                        'like',
                        '%impresora%'
                    );
                }
            )

            ->with([
                'tipoEquipo',
                'marca',
                'departamento',
            ])

            ->orderBy('numero_inventario')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Solamente tintas activas con existencia
        |--------------------------------------------------------------------------
        */

        $tintas = Tinta::query()
            ->where('activo', true)

            ->where(
                function ($query) {

                    $query
                        ->where(
                            'botellas_completas',
                            '>',
                            0
                        )

                        ->orWhere(
                            'porcentaje_botella_abierta',
                            '>',
                            0
                        );
                }
            )

            ->with('marca')

            ->orderBy('nombre')
            ->orderBy('color')
            ->get();

        return view(
            'livewire.inventario.tintas.recargas.index',
            compact(
                'recargas',
                'filters',
                'filterErrors',
                'printerOptions',
                'colorOptions',
                'userOptions',
                'equipos',
                'tintas'
            )
        );
    }
}
