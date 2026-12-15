<?php

declare(strict_types=1);

namespace App\Livewire\Reportes;

use App\Models\User;
use App\Services\Reportes\CatalogoReportes;
use App\Services\Reportes\HistorialReportes;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class Historial extends Component
{
    use WithPagination;

    public const COLUMNAS = ['id' => 'Identificador', 'tipo' => 'Reporte', 'categoria' => 'Categoría', 'fecha' => 'Fecha y hora', 'usuario' => 'Usuario', 'formato' => 'Formato', 'cantidad' => 'Registros', 'estado' => 'Estado'];

    public string $buscar = '';

    public string $desde = '';

    public string $hasta = '';

    public string $tipo = '';

    public string $categoria = '';

    public string $usuario = '';

    public string $formato = '';

    public string $estado = '';

    #[Locked]
    public ?int $detalle = null;

    /** @var list<string> */
    #[Locked]
    public array $visibleColumns = [];

    public function mount(): void
    {
        $this->visibleColumns = auth()->user()->report_preferences['columnas'] ?? array_keys(self::COLUMNAS);
        if (request()->integer('detalle')) {
            $this->verDetalle(request()->integer('detalle'));
        }
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('buscar', 'desde', 'hasta', 'tipo', 'categoria', 'usuario', 'formato', 'estado');
        $this->resetPage();
    }

    public function toggleColumn(string $column): void
    {
        abort_unless(isset(self::COLUMNAS[$column]), 422);
        $columnas = in_array($column, $this->visibleColumns, true) ? array_diff($this->visibleColumns, [$column]) : [...$this->visibleColumns, $column];
        if ($columnas !== []) {
            $this->visibleColumns = array_values($columnas);
            $usuario = auth()->user();
            $usuario->report_preferences = [...($usuario->report_preferences ?? []), 'columnas' => $this->visibleColumns];
            $usuario->save();
        }
    }

    public function verDetalle(int $id): void
    {
        $this->detalle = $id;
    }

    public function cerrarDetalle(): void
    {
        $this->detalle = null;
    }

    public function render(CatalogoReportes $catalogo, HistorialReportes $historial): View
    {
        $actual = auth()->user();
        $reportes = $catalogo->disponibles($actual);
        $consulta = $historial->visibles($actual, $reportes);
        $tipos = array_map(static fn ($reporte): string => $reporte->nombre, $reportes);
        $categorias = array_intersect_key(array_map(static fn (array $datos): string => $datos[0], CatalogoReportes::CATEGORIAS), array_flip(array_column($reportes, 'categoria')));
        $campos = ['tipo' => ['Reporte', $tipos], 'categoria' => ['Categoría', $categorias],
            'formato' => ['Formato', ['pdf' => 'PDF', 'excel' => 'XLSX']],
            'estado' => ['Estado', ['generado' => 'Generado', 'fallido' => 'Fallido', 'pendiente' => 'Pendiente']]];
        if ($actual->can('reportes.historial-global')) {
            $campos['usuario'] = ['Usuario', User::whereIn('id', (clone $consulta)->select('user_id'))->orderBy('name')->pluck('name', 'id')->all()];
        }
        $texto = Str::lower(Str::ascii(trim(mb_substr($this->buscar, 0, 200))));
        if ($texto !== '') {
            $coinciden = array_keys(array_filter($tipos, static fn (string $nombre): bool => str_contains(Str::lower(Str::ascii($nombre)), $texto)));
            $consulta->where(function ($query) use ($texto, $coinciden): void {
                $query->whereIn('report_type', $coinciden)->orWhere('author', 'like', '%'.trim($this->buscar).'%');
                if (preg_match('/^(?:rep-)?(\d+)$/', $texto, $id)) {
                    $query->orWhere('id', (int) $id[1]);
                }
            });
        }
        if ($this->categoria !== '') {
            $consulta->whereIn('report_type', array_keys($catalogo->buscar($reportes, $this->categoria, '')));
        }
        foreach (['tipo' => 'report_type', 'usuario' => 'user_id', 'formato' => 'format', 'estado' => 'status'] as $campo => $columna) {
            if ($this->$campo !== '') {
                $consulta->where($columna, $this->$campo);
            }
        }
        $errores = Validator::make($this->only('desde', 'hasta'), [
            'desde' => 'nullable|date_format:Y-m-d', 'hasta' => ['nullable', 'date_format:Y-m-d', ...($this->desde !== '' ? ['after_or_equal:desde'] : [])],
        ], ['hasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.'])->errors();
        if ($errores->isNotEmpty()) {
            $consulta->whereRaw('1=0');
        } else {
            foreach (['desde' => '>=', 'hasta' => '<='] as $campo => $operador) {
                if ($this->$campo !== '') {
                    $consulta->whereDate('created_at', $operador, $this->$campo);
                }
            }
        }
        $preferencias = $actual->report_preferences ?? [];
        $fecha = ($preferencias['fecha'] ?? '24') === '12' ? 'd/m/Y h:i a' : 'd/m/Y H:i';
        $registros = $consulta->latest('id')->paginate($preferencias['pagina'] ?? 15);
        $seleccion = $this->detalle ? $historial->obtener($actual, $this->detalle) : null;

        return view('livewire.reportes.historial',compact('reportes','campos','categorias','registros','seleccion','errores','preferencias','fecha','historial'));
    }
}
