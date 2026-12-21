<?php

namespace App\Livewire\Administracion\Configuracion;

use App\Services\Compartido\EncabezadoExportacion;
use App\Services\Taller\ConfiguracionTaller;
use App\Services\Taller\ConsecutivosTaller;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Configuración del taller')]
class Taller extends Component
{
    use InteractsWithEncabezado {
        rules as private reglasEncabezado;
        messages as private mensajesEncabezado;
    }

    public string $nombreJefe = '';

    public string $cargoFirmante = '';

    /** @var array<string, string|null> */
    public array $consecutivos = [];

    /** @var array<string, int> */
    #[Locked]
    public array $proximosConsecutivos = [];

    public function boot(): void
    {
        Gate::authorize(ConfiguracionTaller::PERMISO);
    }

    public function mount(ConfiguracionTaller $configuracion, ConsecutivosTaller $consecutivos): void
    {
        $datos = $configuracion->leer();
        $this->texto = implode("\n", $datos['encabezado']['lineas']);
        $this->nombreJefe = $datos['nombreJefe'];
        $this->cargoFirmante = $datos['cargoFirmante'] ?? '';
        $this->proximosConsecutivos = $consecutivos->siguientes();
    }

    public function guardar(ConfiguracionTaller $configuracion): void
    {
        $this->nombreJefe = trim($this->nombreJefe);
        $this->cargoFirmante = trim($this->cargoFirmante);
        $this->validate();
        $lineas = $this->validarLineas();

        $configuracion->guardar($lineas, $this->logo, $this->nombreJefe, $this->cargoFirmante);
        $this->texto = implode("\n", $lineas);
        $this->reset('logo');
        $this->dispatch('toast', type: 'success', title: 'Configuración del taller guardada');
    }

    public function render(ConfiguracionTaller $configuracion): View
    {
        $datos = $configuracion->leer();

        return view('livewire.administracion.configuracion.taller', [
            'imagen' => $this->imagenPrevia($datos['encabezado']),
            'lineas' => array_slice($this->lineas(), 0, EncabezadoExportacion::MAX_LINEAS),
            'heredado' => $datos['heredado'],
        ]);
    }

    public function guardarConsecutivos(ConsecutivosTaller $consecutivos): void
    {
        $validados = $this->validate([
            'consecutivos' => ['array:'.implode(',', array_keys(ConsecutivosTaller::SERIES))],
            'consecutivos.*' => ['nullable', 'digits_between:1,18'],
        ], [
            'consecutivos.*.digits_between' => 'Escribe un consecutivo de hasta 18 dígitos.',
        ]);

        $valores = array_map(static fn (string|int $valor): int => (int) $valor, array_filter($validados['consecutivos'], filled(...)));
        if ($valores !== []) {
            $consecutivos->guardar($valores);
            $this->reset('consecutivos');
            $this->dispatch('toast', type: 'success', title: 'Consecutivos del taller guardados');
        }
        $this->proximosConsecutivos = $consecutivos->siguientes();
    }

    /** @return array<string, array<int, string>> */
    protected function rules(): array
    {
        return [
            ...$this->reglasEncabezado(),
            'nombreJefe' => ['nullable', 'string', 'max:'.ConfiguracionTaller::MAX_NOMBRE_JEFE, 'not_regex:/[\p{Cc}\p{Zl}\p{Zp}]/u'],
            'cargoFirmante' => ['nullable', 'string', 'max:'.ConfiguracionTaller::MAX_CARGO_FIRMANTE, 'not_regex:/[\p{Cc}\p{Zl}\p{Zp}]/u'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            ...$this->mensajesEncabezado(),
            'nombreJefe.max' => 'El nombre admite hasta :max caracteres.',
            'nombreJefe.not_regex' => 'Escribe el nombre en una sola línea y sin caracteres de control.',
            'cargoFirmante.max' => 'El cargo admite hasta :max caracteres.',
            'cargoFirmante.not_regex' => 'Escribe el cargo en una sola línea y sin caracteres de control.',
        ];
    }
}
