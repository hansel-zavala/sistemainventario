<?php

declare(strict_types=1);

namespace App\Livewire\Reportes;

use App\Livewire\NotificaOperaciones;
use App\Services\Movimientos\MovimientosTable;
use App\Services\Reportes\CatalogoReportes;
use App\Services\Reportes\HistorialReportes;
use App\Services\Reportes\OpcionesReporte;
use App\Services\Reportes\ReporteExportable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\MessageBag;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class Generar extends Component
{
    use NotificaOperaciones;
    use WithPagination;

    public const PERIODOS = [
        'hoy' => 'Hoy',
        'semana' => 'Esta semana',
        'mes' => 'Este mes',
        'anterior' => 'Mes anterior',
        'anio' => 'Este año',
        'todo' => 'Todo el historial',
    ];

    #[Locked]
    public string $tipo;

    /** @var array<string, string> */
    public array $filtros = [];

    public string $desde = '';

    public string $hasta = '';

    /** @var array<string, string>|null */
    #[Locked]
    public ?array $aplicados = null;

    /** @var array<string,mixed> */
    public array $opciones = [];

    #[Locked]
    public bool $repetir = false;

    public function mount(string $tipo): void
    {
        $this->tipo = $tipo;
        $usuario = auth()->user();
        $reporte = app(CatalogoReportes::class)->obtener($usuario, $tipo);
        $this->opciones = OpcionesReporte::validar($reporte, ['resumen' => $usuario->report_preferences['resumen'] ?? false]);
        $this->opciones['columnas'] = array_keys($reporte->columnas);
        if ($id = request()->integer('repetir')) {
            $registro = app(HistorialReportes::class)->obtener($usuario, $id);
            abort_unless($registro->report_type === $tipo, 404);
            $this->repetir = true;
            $this->filtros = array_diff_key($registro->filters, ['desde' => true, 'hasta' => true]);
            $this->desde = $registro->filters['desde'] ?? '';
            $this->hasta = $registro->filters['hasta'] ?? '';
            $this->opciones = array_replace($this->opciones, array_intersect_key($registro->options, $this->opciones));
            $this->opciones['columnas'] = array_keys(array_intersect_key($reporte->columnas, $registro->options['columnas']));
        } elseif (request()->has('panel')) {
            $this->filtros = match ([$tipo, request()->query('panel')]) {
                ['inventario.existencias-bajas', 'bajas'] => [],
                ['inventario.equipos', 'activos'], ['inventario.herramientas', 'activos'],
                ['inventario.insumos', 'activos'], ['inventario.tintas', 'activos'] => ['estado' => 'activo'],
                ['inventario.equipos', 'prestados'] => ['estado' => 'activo', 'disponibilidad' => 'prestado'],
                ['movimientos.prestamos', 'activos'] => ['estado' => 'activo'],
                ['movimientos.prestamos', 'parciales'] => ['estado' => 'parcial'],
                ['taller.ingresos', 'pendientes'] => ['estadoAtencion' => 'emitidos_sin_pase'],
                default => abort(422),
            };
            $this->consultar(app(CatalogoReportes::class));
        } elseif (in_array($tipo, ['movimientos.entradas', 'movimientos.salidas', 'movimientos.prestamos', 'movimientos.devoluciones'], true)
            && request()->has(['desde', 'hasta'])) {
            $fechas = request()->validate([
                'desde' => ['required', 'date_format:Y-m-d'],
                'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            ]);
            $this->desde = $fechas['desde'];
            $this->hasta = $fechas['hasta'];
            $this->consultar(app(CatalogoReportes::class));
        }
    }

    public function limpiar(): void
    {
        $this->reset('filtros', 'desde', 'hasta');
        $this->modificar();
    }

    public function modificar(): void
    {
        $this->aplicados = null;
        $this->resetValidation();
        $this->resetPage();
    }

    public function elegirPeriodo(string $periodo): void
    {
        $this->modificar();
        $hoy = today()->toImmutable();
        [$inicio, $fin] = match ($periodo) {
            'hoy' => [$hoy, $hoy],
            'semana' => [$hoy->startOfWeek(1), $hoy->endOfWeek(0)],
            'mes' => [$hoy->startOfMonth(), $hoy->endOfMonth()],
            'anterior' => [$hoy->startOfMonth()->subMonth(), $hoy->startOfMonth()->subDay()],
            'anio' => [$hoy->startOfYear(), $hoy->endOfYear()],
            'todo' => [null, null],
            default => abort(422),
        };
        $this->desde = $inicio?->toDateString() ?? '';
        $this->hasta = $fin?->toDateString() ?? '';
        $this->resetValidation(['desde', 'hasta']);
    }

    public function consultar(CatalogoReportes $catalogo): void
    {
        $reporte = $catalogo->obtener(auth()->user(), $this->tipo);
        $this->modificar();
        $campos = $reporte->filtros($this->seleccion());
        $reglas = $reporte->reglas($campos, $this->desde);

        $datos = $this->validarFormulario($reglas, [
            'filtros.array' => 'Hay filtros no permitidos para este reporte.',
            'filtros.max' => 'Este reporte no admite filtros adicionales.',
            'filtros.*.in' => 'Seleccione una opción válida.',
            'filtros.*.string' => 'Seleccione una opción válida.',
            ...MovimientosTable::FILTER_MESSAGES,
        ]);

        if (empty($this->opciones['detalle']) && empty($this->opciones['resumen'])) {
            $this->addError('opciones', 'Incluye el resumen o el detalle de registros.');

            return;
        }
        $opciones = OpcionesReporte::validar($reporte, $this->opciones);
        $this->opciones = [...$opciones, 'columnas' => array_keys($opciones['columnas'])];
        $this->aplicados = array_filter([
            ...$datos['filtros'],
            'desde' => $datos['desde'] ?? '',
            'hasta' => $datos['hasta'] ?? '',
        ], static fn (?string $valor): bool => filled($valor));
    }

    public function updatedFiltros(mixed $valor, ?string $clave): void
    {
        $reporte = app(CatalogoReportes::class)->obtener(auth()->user(), $this->tipo);
        foreach ($reporte->dependencias[$clave] ?? [] as $campo) {
            unset($this->filtros[$campo]);
        }
        $this->resetValidation();
    }

    public function updating(string $campo): void
    {
        if ($this->aplicados !== null && in_array(explode('.', $campo)[0], ['desde', 'hasta', 'filtros', 'opciones'], true)) {
            $this->modificar();
        }
    }

    /** @return array<string, string> */
    private function seleccion(): array
    {
        return array_filter($this->filtros, 'is_string');
    }

    public function render(CatalogoReportes $catalogo): View
    {
        $reporte = $catalogo->obtener(auth()->user(), $this->tipo);

        $formatos = $this->aplicados === null ? [] : $reporte->formatosPara($this->aplicados);
        $preferido = auth()->user()->report_preferences['formato'] ?? 'pdf';
        if (in_array($preferido, $formatos, true)) {
            $formatos = [$preferido, ...array_diff($formatos, [$preferido])];
        }
        $grupos = OpcionesReporte::grupos($reporte);
        $seleccion = $this->aplicados === null ? null : OpcionesReporte::validar($reporte, $this->opciones);
        $resumen = $seleccion && $seleccion['resumen'] && $reporte instanceof ReporteExportable
            ? OpcionesReporte::resumen($reporte->filas($this->aplicados), $seleccion) : [];

        $resultados = $this->aplicados === null ? null : $reporte->vistaPrevia($this->aplicados);
        if ($this->validandoFormulario && $resultados !== null) {
            $total = $resultados->total();
            if ($total === 0) {
                $this->notificarResultado('Sin resultados', 'No hay registros para los filtros seleccionados.', 'info');
            } else {
                $this->notificarExito('Vista previa generada', $reporte->nombre.' · '.$total.($total === 1 ? ' registro' : ' registros'));
            }
        }

        return view('livewire.reportes.generar', [
            'reporte' => $reporte,
            'erroresFechas' => new MessageBag(array_intersect_key($this->getErrorBag()->messages(), ['desde' => true, 'hasta' => true])),
            'campos' => $reporte->filtros($this->aplicados ?? $this->seleccion()),
            'resultados' => $resultados,
            'totales' => $this->aplicados === null ? [] : $reporte->totales($this->aplicados),
            'formatos' => $formatos, 'grupos' => $grupos, 'resumen' => $resumen, 'columnas' => $seleccion['columnas'] ?? $reporte->columnas,
            'obligatorias' => OpcionesReporte::obligatorias($reporte),
        ]);
    }
}
