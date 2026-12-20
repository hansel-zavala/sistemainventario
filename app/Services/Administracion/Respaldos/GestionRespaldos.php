<?php

namespace App\Services\Administracion\Respaldos;

use App\Models\Auditoria;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

use function Illuminate\Support\defer;

final class GestionRespaldos
{
    public const BLOQUEO = 'inventario:mantenimiento:ejecucion';

    public const ACTIVIDAD = 'inventario:mantenimiento:ultima_revision';

    public const CONFIG = 'configuracion_respaldos';

    public const HISTORIAL = 'historial_respaldos';

    public function revisarInterrupciones(): void
    {
        Cache::lock(self::BLOQUEO, 7200)->get(function (): void {
            DB::table(self::HISTORIAL)->where('estado', 'pendiente')->where('created_at', '<', now()->subMinutes(10))
                ->update(['estado' => 'error', 'error' => 'La solicitud caducó antes de iniciarse. Vuelve a intentarlo.', 'updated_at' => now()]);
            $this->sincronizar();
        });
    }

    public function bajoDemanda(int $id): void
    {
        defer(function () use ($id): void {
            try {
                Cache::lock(self::BLOQUEO, 7200)->block(10, function () use ($id): void {
                    if (! DB::table(self::HISTORIAL)->where('id', $id)->where('origen', 'manual')->where('estado', 'pendiente')->exists()) {
                        return;
                    }
                    if (! config('database.connections.backup')) {
                        app(AccesosMySql::class)->registrarConexiones();
                    }
                    if (function_exists('set_time_limit')) {
                        set_time_limit(7200);
                    }
                    $this->preparar();
                    $this->sincronizar();
                    $this->ejecutar($id, app(MantenimientoInventario::class));
                });
            } catch (Throwable $error) {
                DB::table(self::HISTORIAL)->where('id', $id)->whereIn('estado', ['pendiente', 'procesando'])
                    ->update(['estado' => 'error', 'error' => 'No se pudo procesar la solicitud. Vuelve a intentarlo.', 'updated_at' => now()]);
                app(MantenimientoInventario::class)->fallo('operación manual', $error);
            }
        });
    }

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
        app(RecuperacionInventario::class)->limpiar();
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
        if (in_array($registro->operacion, ['analizar', 'restaurar'], true)) {
            return app(RecuperacionInventario::class)->procesar($registro, $servicio);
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
