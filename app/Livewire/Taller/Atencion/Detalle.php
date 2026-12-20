<?php

namespace App\Livewire\Taller\Atencion;

use App\Livewire\NotificaOperaciones;
use App\Models\IngresoTaller;
use App\Services\Administracion\Auditorias\RegistrarAuditoria;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('components.layouts.app')]
class Detalle extends Component
{
    use NotificaOperaciones;

    #[Locked]
    public ?int $ingresoId = null;

    #[Locked]
    public ?string $etapa = null;

    public function boot(): void
    {
        Gate::authorize('taller.ingresos.ver');
        Gate::authorize('acceder-taller');
    }

    public function mount(?IngresoTaller $ingreso = null, ?string $etapa = null): void
    {
        $this->ingresoId = $ingreso?->id;
        $this->etapa = $etapa;
    }

    public function decidirDiagnostico(string $respuesta): void
    {
        Gate::authorize('taller.ingresos.detalle');
        Gate::authorize('taller.servicio.decidir-diagnostico');
        abort_unless(in_array($respuesta, ['si', 'no'], true), 422);
        abort_if($this->ingresoId === null || ($this->etapa !== null && $this->etapa !== 'servicio'), 403);

        DB::transaction(function () use ($respuesta): void {
            $ingreso = IngresoTaller::query()->findOrFail($this->ingresoId);
            abort_unless($ingreso->emitido() && $ingreso->firmado(), 403);
            $servicio = $ingreso->servicio()->lockForUpdate()->first();
            abort_unless($servicio !== null, 409, 'Registra primero la hoja de servicio.');
            abort_if(
                $servicio->diagnostico()->lockForUpdate()->first(['id']) !== null
                    || $servicio->paseSalida()->lockForUpdate()->first(['id']) !== null,
                409,
                'La decisión ya no puede cambiarse.',
            );

            $servicio->diagnostico_requerido = $respuesta === 'si';
            RegistrarAuditoria::guardarActualizacion($servicio, ['diagnostico_requerido']);
        }, 3);

        $this->notificarResultado('Decisión registrada', $respuesta === 'si' ? 'El equipo requiere diagnóstico.' : 'Se omitió el diagnóstico.', redirigir: true);
        $siguiente = $respuesta === 'si' ? 'diagnostico' : 'pase';
        if (Gate::denies($respuesta === 'si' ? 'taller.diagnostico.crear' : 'taller.pases.crear')) {
            $siguiente = 'servicio';
        }
        $this->redirectRoute('taller.atencion.ver', [
            'ingreso' => $this->ingresoId,
            'etapa' => $siguiente,
        ]);
    }

    public function render(): View
    {
        Gate::authorize($this->ingresoId === null ? 'taller.ingresos.crear' : 'taller.ingresos.detalle');
        $ingreso = $this->ingresoId === null ? null : IngresoTaller::query()
            ->with(['servicio.diagnostico', 'servicio.paseSalida'])
            ->findOrFail($this->ingresoId);
        $puedeContinuar = $ingreso?->emitido() && $ingreso->firmado();
        $servicio = $ingreso?->servicio;
        $diagnostico = $servicio?->diagnostico;
        $pase = $servicio?->paseSalida;
        $diagnosticoRequerido = $servicio?->diagnostico_requerido;
        $puedeDiagnostico = $diagnostico !== null || ($pase === null && $diagnosticoRequerido === true);
        $puedePase = $servicio?->puedeAvanzarAPase() ?? false;
        $puedeDocumentos = $puedeContinuar && $pase !== null;
        $etapaActual = $this->etapa ?? match (true) {
            ! $puedeContinuar => 'ingreso',
            $puedeDocumentos => 'documentos',
            $puedePase => 'pase',
            $puedeDiagnostico => 'diagnostico',
            default => 'servicio',
        };
        $accesos = [
            'ingreso' => true,
            'servicio' => Gate::allows($servicio ? 'taller.servicio.ver' : 'taller.servicio.crear'),
            'diagnostico' => Gate::allows($diagnostico ? 'taller.diagnostico.ver' : 'taller.diagnostico.crear'),
            'pase' => Gate::allows($pase ? 'taller.pases.ver' : 'taller.pases.crear'),
            'documentos' => Gate::allows('taller.pases.ver'),
        ];
        if ($this->etapa === null && ! $accesos[$etapaActual]) {
            $etapaActual = 'ingreso';
        }
        abort_unless($accesos[$etapaActual] ?? false, 403);
        abort_if($etapaActual !== 'ingreso' && ! $puedeContinuar, 403, 'Adjunta la hoja de ingreso firmada para continuar a Servicio.');
        abort_if($etapaActual === 'diagnostico' && ! $puedeDiagnostico, 403);
        abort_if($etapaActual === 'pase' && ! $puedePase, 403);
        abort_if($etapaActual === 'documentos' && ! $puedeDocumentos, 403, 'Emite el pase de salida para abrir los documentos.');

        $puedeCambiarDecision = Gate::allows('taller.servicio.decidir-diagnostico') && $servicio !== null && $diagnostico === null && $pase === null;
        $estadoDiagnostico = match (true) {
            $diagnostico !== null => 'Registrado',
            $diagnosticoRequerido === false => 'Omitido',
            $pase !== null => 'Sin diagnóstico registrado',
            $servicio !== null && $diagnosticoRequerido === null => 'Pendiente de responder',
            default => 'Pendiente',
        };
        $etapas = [
            'ingreso' => ['Ingreso', $ingreso?->estado() ?? 'Por registrar', $puedeContinuar, $ingreso !== null],
            'servicio' => ['Servicio', $servicio ? 'Registrado' : ($puedeContinuar ? 'Por registrar' : 'Requiere firma'), $servicio !== null, $puedeContinuar],
            'diagnostico' => ['Diagnóstico', $estadoDiagnostico, $diagnostico !== null, $puedeContinuar && $puedeDiagnostico],
            'pase' => ['Pase de salida', $pase ? 'Emitido' : 'Pendiente', $pase !== null, $puedeContinuar && $puedePase],
            'documentos' => ['Documentos', $puedeDocumentos ? 'Disponibles' : 'Requiere pase', false, $puedeDocumentos],
        ];

        $etapas = array_intersect_key($etapas, array_filter($accesos));

        return view('livewire.taller.atencion.detalle', compact(
            'ingreso', 'puedeContinuar', 'servicio', 'diagnostico', 'pase', 'etapas', 'etapaActual', 'puedeCambiarDecision', 'diagnosticoRequerido', 'estadoDiagnostico',
        ));
    }
}
