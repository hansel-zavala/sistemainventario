<?php

namespace App\Livewire\Administracion\Configuracion;

use App\Services\Compartido\EncabezadoExportacion as Configuracion;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Layout('components.layouts.app')]
#[Title('Encabezado de exportación')]
class EncabezadoExportacion extends Component
{
    use WithFileUploads;

    public string $texto = '';

    public ?TemporaryUploadedFile $logo = null;

    public function boot(): void
    {
        Gate::authorize(Configuracion::PERMISO);
    }

    public function mount(Configuracion $configuracion): void
    {
        $this->texto = implode("\n", $configuracion->leer()['lineas']);
    }

    public function updatedLogo(): void
    {
        $this->validateOnly('logo');
    }

    public function guardar(Configuracion $configuracion): void
    {
        $this->validate();
        $lineas = $this->lineas();
        Validator::make(
            ['lineas' => $lineas],
            ['lineas' => ['required', 'array', 'max:'.Configuracion::MAX_LINEAS], 'lineas.*' => ['string', 'max:120', 'not_regex:/[\\x00-\\x1F\\x7F]/u']],
            [
                'lineas.required' => 'Escribe al menos una línea para el encabezado.',
                'lineas.max' => 'El encabezado admite hasta ocho líneas.',
                'lineas.*.max' => 'Cada línea admite hasta 120 caracteres.',
                'lineas.*.not_regex' => 'Escribe las líneas con texto sin tabulaciones ni caracteres de control.',
            ],
        )->validate();

        $configuracion->guardar($lineas, $this->logo);
        $this->texto = implode("\n", $lineas);
        $this->reset('logo');
        $this->dispatch('toast', type: 'success', title: 'Encabezado guardado', message: 'Las próximas exportaciones de Inventario, Movimientos, Catálogos e Historial de movimientos usarán el encabezado actualizado.');
    }

    public function render(Configuracion $configuracion): View
    {
        return view('livewire.administracion.configuracion.encabezado-exportacion', [
            'imagen' => $this->logo && ! $this->getErrorBag()->has('logo')
                ? $this->logo->temporaryUrl()
                : Configuracion::imagen($configuracion->leer()),
            'lineas' => array_slice($this->lineas(), 0, Configuracion::MAX_LINEAS),
        ]);
    }

    /** @return array<string, array<int, string>> */
    protected function rules(): array
    {
        return [
            'texto' => ['string', 'max:1200'],
            'logo' => ['nullable', 'image', 'mimetypes:image/png,image/jpeg', 'max:512', 'dimensions:max_width=1200,max_height=1200'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'texto.max' => 'El texto del encabezado no puede superar 1200 caracteres.',
            'logo.image' => 'Selecciona una imagen PNG o JPEG.',
            'logo.mimetypes' => 'Selecciona una imagen PNG o JPEG.',
            'logo.max' => 'El logo no puede superar los 512 KB.',
            'logo.dimensions' => 'El logo no puede superar los 1200 × 1200 píxeles.',
        ];
    }

    /** @return list<string> */
    private function lineas(): array
    {
        $partes = preg_split('/\\R/u', $this->texto) ?: [];

        return array_values(array_filter(array_map(trim(...), $partes), fn (string $linea): bool => $linea !== ''));
    }
}
