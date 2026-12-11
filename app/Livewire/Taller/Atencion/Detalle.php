<?php

namespace App\Livewire\Taller\Atencion;

use App\Models\IngresoTaller;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('components.layouts.app')]
class Detalle extends Component
{
    #[Locked]
    public ?int $ingresoId = null;

    #[Locked]
    public string $etapa = 'ingreso';

    public function boot(): void
    {
        Gate::authorize('acceder-taller');
    }

    public function mount(?IngresoTaller $ingreso = null, ?string $etapa = null): void
    {
        $this->ingresoId = $ingreso?->id;
        $this->etapa = $etapa ?? ($ingreso?->firmado() ? 'servicio' : 'ingreso');
    }

    public function render(): View
    {
        $ingreso = $this->ingresoId === null ? null : IngresoTaller::query()
            ->with(['servicio.diagnostico', 'servicio.paseSalida'])
            ->findOrFail($this->ingresoId);
        $puedeContinuar = $ingreso?->emitido() && $ingreso->firmado();
        abort_if($this->etapa === 'servicio' && ! $puedeContinuar, 403, 'Adjunta la hoja de ingreso firmada para continuar a Servicio.');

        $servicio = $ingreso?->servicio;
        $diagnostico = $servicio?->diagnostico;
        $pase = $servicio?->paseSalida;
        $etapas = [
            'ingreso' => ['Ingreso', $ingreso?->estado() ?? 'Por registrar', $puedeContinuar],
            'servicio' => ['Servicio', $servicio ? 'Registrado' : ($puedeContinuar ? 'Por registrar' : 'Requiere firma'), $servicio !== null],
            'diagnostico' => ['Diagnóstico', $diagnostico ? 'Registrado' : ($pase ? 'Sin diagnóstico registrado' : 'Pendiente'), $diagnostico !== null],
            'pase' => ['Pase de salida', $pase ? 'Emitido' : 'Pendiente', $pase !== null],
        ];

        return view('livewire.taller.atencion.detalle', compact('ingreso', 'puedeContinuar', 'servicio', 'diagnostico', 'pase', 'etapas'));
    }
}
