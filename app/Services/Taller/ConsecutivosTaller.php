<?php

namespace App\Services\Taller;

use App\Models\IngresoTaller;
use App\Models\PaseSalida;
use App\Models\ServicioTaller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ConsecutivosTaller
{
    public const TABLA = 'taller_consecutivos';

    public const SERVICIO = 'servicio';

    public const INGRESO = 'ingreso';

    public const PASE_SALIDA = 'pase_salida';

    public const SERIES = [
        self::SERVICIO => 'Hoja de servicio',
        self::INGRESO => 'Ingreso',
        self::PASE_SALIDA => 'Pase de salida',
    ];

    /** @return array<string, int> */
    public function siguientes(): array
    {
        $guardados = DB::table(self::TABLA)->pluck('siguiente_numero', 'serie');
        $siguientes = [];
        foreach (array_keys(self::SERIES) as $serie) {
            $siguientes[$serie] = max((int) $guardados[$serie], $this->mayorEmitido($serie) + 1);
        }

        return $siguientes;
    }

    /** @param array<string, int> $valores */
    public function guardar(array $valores): void
    {
        DB::transaction(function () use ($valores): void {
            $series = DB::table(self::TABLA)->whereIn('serie', array_keys($valores))
                ->orderBy('serie')->lockForUpdate()->pluck('serie');
            foreach ($series as $serie) {
                $menorPermitido = $this->mayorEmitido($serie) + 1;
                if ($valores[$serie] < $menorPermitido) {
                    throw ValidationException::withMessages([
                        'consecutivos.'.$serie => 'El próximo número debe ser al menos '.self::formatear($serie, $menorPermitido).'.',
                    ]);
                }
                DB::table(self::TABLA)->where('serie', $serie)->update(['siguiente_numero' => $valores[$serie]]);
            }
        }, 3);
    }

    /** Se ejecuta dentro de la transacción que registra o emite el documento. */
    public function asignar(string $serie, ?int $registroEnCreacion = null): int
    {
        $consulta = DB::table(self::TABLA)->where('serie', $serie);
        $contador = (int) (clone $consulta)->lockForUpdate()->firstOrFail()->siguiente_numero;
        $numero = max($contador, $this->mayorEmitido($serie, $registroEnCreacion) + 1);
        $consulta->update(['siguiente_numero' => $numero + 1]);

        return $numero;
    }

    public static function formatear(string $serie, int $numero): string
    {
        return match ($serie) {
            self::SERVICIO => ServicioTaller::formatearFolio($numero),
            self::INGRESO => IngresoTaller::formatearFolio($numero),
            self::PASE_SALIDA => PaseSalida::formatearFolio($numero),
        };
    }

    private function mayorEmitido(string $serie, ?int $registroEnCreacion = null): int
    {
        if ($serie === self::INGRESO) {
            return (int) DB::table('ingresos_taller')->where('folio', 'like', 'T-%')
                ->selectRaw('MAX(CAST(SUBSTR(folio, 3) AS DECIMAL(19, 0))) AS mayor')->first()->mayor;
        }

        $tabla = match ($serie) {
            self::SERVICIO => 'servicios_taller',
            self::PASE_SALIDA => 'pases_salida',
        };
        $documentos = DB::table($tabla);
        $persistido = (int) (clone $documentos)->max('consecutivo');
        $documentos->whereNull('consecutivo');
        if ($registroEnCreacion !== null) {
            $documentos->where('id', '<>', $registroEnCreacion);
        }
        $anterior = (int) $documentos->max('id');

        return max($persistido, $anterior);
    }
}
