<?php

declare(strict_types=1);

namespace App\Livewire\Reportes;

use App\Services\MovimientosTable;
use App\Services\Reportes\CatalogoReportes;
use Illuminate\Contracts\View\View;
use Illuminate\Support\MessageBag;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class Generar extends Component
{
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

    public function mount(string $tipo): void
    {
        $this->tipo = $tipo;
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
        $reglas = $reporte->reglas($campos);

        if ($reporte->historico) {
            $reglas['desde'] = ['nullable', 'date_format:Y-m-d'];
            $reglas['hasta'] = ['nullable', 'date_format:Y-m-d', ...($this->desde !== '' ? ['after_or_equal:desde'] : [])];
        }

        $datos = $this->validate($reglas, [
            'filtros.array' => 'Hay filtros no permitidos para este reporte.',
            'filtros.max' => 'Este reporte no admite filtros adicionales.',
            'filtros.*.in' => 'Seleccione una opción válida.',
            'filtros.*.string' => 'Seleccione una opción válida.',
            ...MovimientosTable::FILTER_MESSAGES,
        ]);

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

    /** @return array<string, string> */
    private function seleccion(): array
    {
        return array_filter($this->filtros, 'is_string');
    }

    public function render(CatalogoReportes $catalogo): View
    {
        $reporte = $catalogo->obtener(auth()->user(), $this->tipo);

        return view('livewire.reportes.generar', [
            'reporte' => $reporte,
            'erroresFechas' => new MessageBag(array_intersect_key($this->getErrorBag()->messages(), ['desde' => true, 'hasta' => true])),
            'campos' => $reporte->filtros($this->aplicados ?? $this->seleccion()),
            'resultados' => $this->aplicados === null ? null : $reporte->vistaPrevia($this->aplicados),
        ]);
    }
}
