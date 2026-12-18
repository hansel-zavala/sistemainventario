<?php

namespace App\Services;

use App\Models\Auditoria;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

final class GestionRespaldos
{
    public const CONFIG = 'configuracion_respaldos';

    public const HISTORIAL = 'historial_respaldos';

    public function configuracion(): object
    {
        return DB::table(self::CONFIG)->where('id', 1)->firstOrFail();
    }

    public function preparar(): ?object
    {
        if (! Schema::hasTable(self::CONFIG)) {
            return null;
        }
        $config = $this->configuracion();
        config([
            'database.respaldo_externo' => $config->externo ? $config->carpeta : null,
            'database.validar_carpeta_respaldo' => true,
            'database.respaldo_alerta' => $config->correo,
        ]);

        return $config;
    }

    public function auditar(string $accion, int $id): void
    {
        Auditoria::create([
            'modelo' => 'respaldos', 'registro_id' => $id, 'accion' => $accion,
            'usuario_id' => auth()->id(), 'ip_address' => request()->ip(),
        ]);
    }

    /** @return array<string,int> */
    public function locales(): array
    {
        $ruta = storage_path('app/private/inventario');
        $archivos = [];
        foreach (app(MantenimientoInventario::class)->copias($ruta) as $nombre => $fecha) {
            $archivos[$nombre] = (int) filesize($ruta.'/'.$nombre);
        }

        return $archivos;
    }

    public function archivo(int $id): string
    {
        $nombre = DB::table(self::HISTORIAL)->where('id', $id)->where('operacion', 'generar')->value('archivo');
        abort_unless($nombre && isset($this->locales()[$nombre]), 404);

        return $nombre;
    }

    public function solicitar(?int $id = null, bool $automatico = false, bool $mensual = false): int
    {
        return DB::transaction(function () use ($id, $automatico, $mensual): int {
            DB::table(self::CONFIG)->where('id', 1)->lockForUpdate()->firstOrFail();
            if (DB::table(self::HISTORIAL)->whereIn('estado', ['pendiente', 'procesando'])->exists()) {
                throw ValidationException::withMessages(['operacion' => 'Ya hay una operación en curso.']);
            }

            $registro = DB::table(self::HISTORIAL)->insertGetId([
                'origen' => $automatico ? 'automático' : 'manual',
                'operacion' => $id || $mensual ? 'verificar' : 'generar',
                'externo' => $mensual && (bool) config('database.respaldo_externo'),
                'estado' => 'pendiente', 'archivo' => $id ? $this->archivo($id) : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->auditar($id || $mensual ? 'verificar_respaldo' : 'generar_respaldo', $registro);

            return $registro;
        });
    }

    public function sincronizar(): void
    {
        DB::table(self::HISTORIAL)->where('estado', 'procesando')->where('updated_at', '<', now()->subHours(2))
            ->update(['estado' => 'error', 'error' => 'La ejecución fue interrumpida.', 'updated_at' => now()]);
        $nombres = array_keys($this->locales());
        $registrados = DB::table(self::HISTORIAL)->where('operacion', 'generar')->whereIn('archivo', $nombres)->pluck('archivo')->all();
        foreach (array_diff($nombres, $registrados) as $nombre) {
            $ruta = storage_path('app/private/inventario/'.$nombre);
            DB::table(self::HISTORIAL)->insert([
                'origen' => 'previo', 'operacion' => 'generar', 'estado' => 'disponible',
                'archivo' => $nombre, 'bytes' => filesize($ruta),
                'created_at' => date('Y-m-d H:i:s', filemtime($ruta)), 'updated_at' => now(),
            ]);
        }
    }

    public function ejecutar(int $id, MantenimientoInventario $servicio): bool
    {
        $registro = DB::table(self::HISTORIAL)->where('id', $id)->firstOrFail();
        if (! DB::table(self::HISTORIAL)->where('id', $id)->where('estado', 'pendiente')
            ->update(['estado' => 'procesando', 'updated_at' => now()])) {
            return false;
        }
        $generar = $registro->operacion === 'generar';
        try {
            $archivo = $generar ? $servicio->diario() : $servicio->verificar($registro->archivo, false, (bool) $registro->externo);
            $datos = ['estado' => 'completado', 'archivo' => basename($archivo), 'bytes' => filesize($archivo),
                'externo' => $generar ? (bool) config('database.respaldo_externo') : (bool) $registro->externo];
        } catch (Throwable $error) {
            $local = $generar ? $servicio->ultimoLocal() : null;
            $datos = ['estado' => 'error', 'error' => $generar ? 'Falló la generación del respaldo.' : 'No se pudo comprobar la restauración.'];
            if ($local && is_file($local)) {
                $datos = ['estado' => 'parcial', 'archivo' => basename($local), 'bytes' => filesize($local),
                    'error' => 'Copia local conservada. Revise el destino externo y la rotación.'];
            }
            $servicio->fallo($registro->operacion, $error);
        }
        DB::table(self::HISTORIAL)->where('id', $id)->update($datos + ['updated_at' => now()]);

        return $datos['estado'] === 'completado';
    }
}
