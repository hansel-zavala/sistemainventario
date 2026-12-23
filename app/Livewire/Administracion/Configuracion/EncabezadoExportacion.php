<?php

namespace App\Livewire\Administracion\Configuracion;

use App\Services\Compartido\CatalogoExportaciones;
use App\Services\Compartido\DisenoExportaciones;
use App\Services\Compartido\EncabezadoExportacion as Configuracion;
use App\Services\Compartido\OpcionesDisenoExportaciones;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Diseño de exportaciones')]
class EncabezadoExportacion extends Component
{
    use InteractsWithEncabezado;

    /** @var array<string, mixed> */
    public array $encabezado = [];

    /** @var array{tamano: int, alineacion: string, negrita: bool, color: string} */
    public array $titulos = [];

    /** @var array<string, string> */
    public array $personalizados = [];

    /** @var array<string, bool|string|int> */
    public array $pie = [];

    public string $plantilla = 'institucional';

    /** @var array{activas: bool, responsables: list<array{activa: bool, nombre: string, cargo: string, responsabilidad: string}>, alineacion: string, espacio: int, todas: bool, documentos: list<string>} */
    public array $firmas = [];

    /** @var array{papel: string, orientacion: string, superior: ?int, inferior: ?int, izquierdo: ?int, derecho: ?int} */
    public array $pagina = [];

    /** @var array<string, array{grupo: string, titulo: string, formatos: list<string>, firmasPropias: bool, id: string}> */
    protected array $documentos = [];

    /** @var array<string, string> */
    protected array $idsTitulosEditables = [];

    public bool $eliminarLogo = false;

    #[Locked]
    public bool $restaurando = false;

    public function boot(CatalogoExportaciones $catalogo): void
    {
        Gate::authorize(Configuracion::PERMISO);

        // Livewire interpreta los puntos de los identificadores como rutas anidadas.
        foreach ($catalogo->todas() as $id => $documento) {
            $clave = str_replace('.', ':', $id);
            $this->documentos[$clave] = ['id' => $id, ...$documento];
            if (! CatalogoExportaciones::tituloDeTaller($id)) {
                $this->idsTitulosEditables[$clave] = $id;
            }
        }
    }

    public function mount(DisenoExportaciones $diseno): void
    {
        $this->cargar($diseno->leer());
    }

    /** @param array<string, array<string, mixed>> $datos */
    private function cargar(array $datos): void
    {
        $encabezado = $datos['encabezado'];
        $this->texto = implode("\n", $encabezado['lineas']);
        unset($encabezado['lineas']);
        $this->encabezado = $encabezado;
        $this->pie = $datos['pie'];
        $this->firmas = $datos['firmas'];
        $this->plantilla = $datos['tablas']['plantilla'];
        $this->pagina = $datos['pagina'];
        $this->titulos = $datos['titulos'];
        unset($this->titulos['personalizados']);
        $this->personalizados = [];
        foreach ($this->idsTitulosEditables as $campo => $id) {
            $this->personalizados[$campo] = $datos['titulos']['personalizados'][$id] ?? '';
        }
        $this->reset('logo', 'eliminarLogo', 'restaurando');
        $this->resetValidation();
    }

    public function descartar(DisenoExportaciones $diseno): void
    {
        $this->cargar($diseno->leer());
        $this->dispatch('diseno-sincronizado');
    }

    public function restablecer(DisenoExportaciones $diseno, Configuracion $configuracion): void
    {
        $this->cargar(OpcionesDisenoExportaciones::INICIALES);
        $this->eliminarLogo = $configuracion->leer()['personalizado'];
        $this->restaurando = $this->eliminarLogo || $diseno->leer() !== OpcionesDisenoExportaciones::INICIALES;
        $this->dispatch('diseno-restablecido');
        $this->dispatch('toast', type: 'info', title: 'Valores predeterminados', message: 'Revisa el diseño antes de guardar los cambios.');
    }

    public function quitarLogo(): void
    {
        $this->reset('logo');
        $this->eliminarLogo = true;
        $this->resetValidation('logo');
        $this->dispatch('logo-retirado');
    }

    public function guardar(DisenoExportaciones $diseno): void
    {
        $this->validate();
        $lineas = preg_split('/\R/u', $this->texto) ?: [];
        if (trim($this->texto) === '') {
            $this->addError('lineas', 'Escribe al menos una línea para el encabezado.');

            return;
        }

        $datos = OpcionesDisenoExportaciones::INICIALES;
        $datos['encabezado'] = ['lineas' => $lineas] + $this->encabezado;
        $datos['pie'] = $this->pie;
        $datos['firmas'] = $this->firmas;
        $datos['tablas'] = ['plantilla' => $this->plantilla];
        $datos['pagina'] = $this->pagina;
        $datos['titulos'] = ['personalizados' => []] + $this->titulos;
        foreach ($this->idsTitulosEditables as $campo => $id) {
            $titulo = $this->personalizados[$campo] ?? '';
            if (! is_string($titulo) || trim($titulo) !== '') {
                $datos['titulos']['personalizados'][$id] = $titulo;
            }
        }

        if ($this->restaurando && $datos === OpcionesDisenoExportaciones::INICIALES && ! $this->logo) {
            $diseno->restablecer();
        } else {
            $diseno->guardar($datos, $this->logo, $this->eliminarLogo && ! $this->logo);
        }

        $this->descartar($diseno);
        $this->dispatch('toast', type: 'success', title: 'Cambios guardados', message: 'La configuración del diseño de exportaciones se ha guardado correctamente.');
    }

    public function render(Configuracion $configuracion): View
    {
        $guardado = $configuracion->leer();
        $compatibles = collect($this->documentos)->where('firmasPropias', false);

        return view('livewire.administracion.configuracion.encabezado-exportacion', [
            'imagen' => Configuracion::imagen($guardado),
            'personalizado' => $guardado['personalizado'],
            'documentos' => collect($this->documentos)->groupBy('grupo', preserveKeys: true),
            'titulosEditables' => collect(array_intersect_key($this->documentos, $this->idsTitulosEditables))->groupBy('grupo', preserveKeys: true),
            'estiloTituloInicial' => OpcionesDisenoExportaciones::INICIALES['titulos'],
            'documentosFirmables' => $compatibles->groupBy('grupo', preserveKeys: true),
            'idsFirmables' => $compatibles->pluck('id')->all(),
            'plantillas' => OpcionesDisenoExportaciones::PLANTILLAS,
            'papeles' => OpcionesDisenoExportaciones::PAPELES,
        ]);
    }
}
