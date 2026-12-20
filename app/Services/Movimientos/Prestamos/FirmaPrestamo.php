<?php

namespace App\Services\Movimientos\Prestamos;

use App\Models\Departamento;
use App\Models\Equipo;
use App\Models\Prestamo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class FirmaPrestamo
{
    public function adjuntar(int $id, UploadedFile $archivo): void
    {
        $ruta = $archivo->store('prestamos/'.$id, 'local');

        if (! $ruta) {
            throw ValidationException::withMessages(['archivo' => 'No se pudo guardar la hoja. Inténtelo nuevamente.']);
        }

        try {
            DB::transaction(function () use ($id, $ruta): void {
                $prestamo = $this->pendiente($id);
                if ($prestamo->fecha_prevista_devolucion->lessThanOrEqualTo(now())) {
                    throw ValidationException::withMessages(['archivo' => 'La fecha de devolución ya pasó. Cancele la reserva y registre un nuevo préstamo.']);
                }

                $equipos = $prestamo->detalles()->whereNotNull('equipo_id')->pluck('equipo_id');
                if ($equipos->isNotEmpty()) {
                    $informaticaId = Departamento::informaticaId();
                    $validos = Equipo::query()->whereKey($equipos)->where('activo', true)
                        ->where('departamento_id', $informaticaId)->orderBy('id')->lockForUpdate()->get(['id']);

                    if ($informaticaId === null || $validos->count() !== $equipos->count()) {
                        throw ValidationException::withMessages([
                            'archivo' => 'Todos los equipos deben estar activos y pertenecer a Informática. Revise la reserva antes de entregar.',
                        ]);
                    }
                }

                $prestamo->update([
                    'estado' => 'activo',
                    'archivo_firmado' => $ruta,
                    'firma_adjuntada_at' => now(),
                    'firma_adjuntada_por' => auth()->id(),
                ]);
            }, 3);
        } catch (Throwable $error) {
            Storage::disk('local')->delete($ruta);
            throw $error;
        }
    }

    public function cancelar(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $prestamo = $this->pendiente($id);
            $prestamo->detalles()->update(['estado' => 'cancelado']);
            $prestamo->update(['estado' => 'cancelado']);
        }, 3);
    }

    private function pendiente(int $id): Prestamo
    {
        $prestamo = Prestamo::query()->lockForUpdate()->findOrFail($id);
        abort_unless($prestamo->estado === 'pendiente_firma', 409);

        return $prestamo;
    }
}
