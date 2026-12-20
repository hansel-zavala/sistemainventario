<?php

declare(strict_types=1);

namespace App\Livewire\Administracion\Configuracion;

use App\Services\Administracion\Respaldos\CarpetasRespaldo;
use App\Services\Administracion\Respaldos\GestionRespaldos;
use App\Services\Administracion\Respaldos\RecuperacionInventario;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Respaldos')]
class Respaldos extends Component
{
    use WithPagination;

    public bool $automatico = true;

    public bool $externo = false;

    public string $hora = '02:05';

    public ?string $correo = null;

    #[Locked]
    public string $carpeta = '';

    /** @var list<string> */
    #[Locked]
    public array $opciones = [];

    /** @var list<string> */
    #[Locked]
    public array $niveles = [];

    #[Locked]
    public bool $habilitado = false;

    public string $aviso = '';

    private GestionRespaldos $gestion;

    public function boot(GestionRespaldos $gestion): void
    {
        abort_unless(auth()->user()?->esSuperadministradorActivo(), 403);
        $this->gestion = $gestion;
    }

    public function mount(): void
    {
        $this->habilitado = Schema::hasTable(GestionRespaldos::CONFIG) && Schema::hasTable(GestionRespaldos::HISTORIAL);
        if ($this->habilitado) {
            if (! app()->isProduction()) {
                $this->gestion->revisarInterrupciones();
            }
            $config = $this->gestion->configuracion();
            $this->automatico = app()->isProduction() && (bool) $config->automatico;
            $this->hora = $config->hora;
            $this->externo = (bool) $config->externo;
            $this->carpeta = $config->carpeta ?? '';
            $this->correo = $config->correo;
        }
    }

    public function explorar(?int $indice = null): void
    {
        $this->resetErrorBag('carpeta');
        if ($indice === null) {
            $this->niveles = [];
        } elseif ($indice === -1) {
            array_pop($this->niveles);
        } else {
            abort_unless(isset($this->opciones[$indice]), 422);
            $this->niveles[] = $this->opciones[$indice];
        }
        $this->opciones = [];
        $this->opciones = app(CarpetasRespaldo::class)->listar(last($this->niveles) ?: '');
    }

    public function elegir(): void
    {
        $this->carpeta = app(CarpetasRespaldo::class)->probar(last($this->niveles) ?: '');
        $this->aviso = 'Ubicación comprobada. Guarda los cambios para aplicarla.';
        $this->dispatch('carpeta-elegida');
    }

    public function probar(): void
    {
        $this->resetErrorBag('carpeta');
        app(CarpetasRespaldo::class)->probar($this->carpeta);
        $this->aviso = 'La carpeta permite escribir y eliminar archivos.';
    }

    public function guardar(): void
    {
        $this->aviso = '';
        $this->validate(['hora' => 'required|date_format:H:i', 'correo' => 'nullable|email|max:254'], [
            'hora.*' => 'Indica una hora válida.', 'correo.*' => 'Indica un correo electrónico válido.',
        ]);
        if ($this->externo) {
            app(CarpetasRespaldo::class)->probar($this->carpeta);
        }
        DB::transaction(function (): void {
            DB::table(GestionRespaldos::CONFIG)->where('id', 1)->lockForUpdate()->firstOrFail();
            if (DB::table(GestionRespaldos::HISTORIAL)->whereIn('estado', ['pendiente', 'procesando'])->exists()) {
                $this->addError('operacion', 'Espera a que termine la operación antes de cambiar la configuración.');

                return;
            }
            DB::table(GestionRespaldos::CONFIG)->where('id', 1)->update([
                ...(app()->isProduction() ? ['automatico' => $this->automatico, 'hora' => $this->hora] : []),
                'externo' => $this->externo,
                'carpeta' => $this->carpeta ?: null, 'correo' => $this->correo ?: null, 'updated_at' => now(),
            ]);
            $this->gestion->auditar('configurar_respaldos', 1);
            $this->aviso = 'Configuración guardada.';
        });
    }

    public function generar(): void
    {
        $this->gestion->bajoDemanda($this->gestion->solicitar());
        $this->resetPage();
        $this->aviso = 'Respaldo solicitado. Puedes salir de esta pantalla.';
    }

    public function verificar(int $id): void
    {
        abort_unless($id > 0, 404);
        $this->gestion->bajoDemanda($this->gestion->solicitar($id));
        $this->resetPage();
        $this->aviso = 'Verificación solicitada en una base temporal.';
    }

    public function render(): View
    {
        if (! $this->habilitado) {
            return view('livewire.administracion.configuracion.respaldos');
        }
        $config = $this->gestion->configuracion();
        $locales = $this->gestion->locales();
        $consulta = DB::table(GestionRespaldos::HISTORIAL);
        $historial = (clone $consulta)->latest('created_at')->latest('id')->paginate(8);
        $ocupado = (clone $consulta)->whereIn('estado', ['pendiente', 'procesando'])->exists();
        $ultimo = (clone $consulta)->where('operacion', 'generar')->whereIn('estado', ['completado', 'parcial', 'disponible'])->max('created_at');
        $proximo = now()->setTimeFromTimeString($config->hora);
        if ($consulta->where('origen', 'automático')->where('operacion', 'generar')->where('created_at', '>=', today())->exists()) {
            $proximo->addDay();
        }
        $indicadores = [
            'Último respaldo' => $ultimo ? date('d/m/Y H:i', strtotime($ultimo)) : 'Sin registros',
            'Próxima ejecución' => ! app()->isProduction() || ! $config->automatico ? 'Manual' : ($proximo->isPast() ? 'Pendiente' : $proximo->format('d/m/Y H:i')),
            'Copias locales' => count($locales),
            'Espacio local' => number_format(array_sum($locales) / 1048576, 2).' MB',
        ];

        $vista = app(RecuperacionInventario::class)->vista(session('recuperacion'), auth()->user());

        return view('livewire.administracion.configuracion.respaldos', compact('historial', 'locales', 'ocupado', 'indicadores', 'config', 'vista'));
    }
}
