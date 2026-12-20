<?php

namespace App\Services\Administracion\Respaldos;

use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class RecuperacionInventario
{
    private const HISTORIAL = GestionRespaldos::HISTORIAL;

    private function ruta(string $token): string
    {
        if (! preg_match('/^[a-f0-9]{48}$/D', $token)) {
            throw new RuntimeException('Solicitud inválida.');
        }

        return storage_path('app/private/recuperacion/'.$token);
    }

    /** @param array<string,mixed> $datos */
    private function escribir(string $token, array $datos): void
    {
        $texto = Crypt::encryptString(json_encode($datos, JSON_THROW_ON_ERROR));
        if (File::put($this->ruta($token).'.meta', $texto, true) !== strlen($texto)) {
            throw new RuntimeException('No se pudo guardar la solicitud.');
        }
    }

    /** @return array<string,mixed> */
    private function leer(string $token): array
    {
        $datos = json_decode(Crypt::decryptString(File::get($this->ruta($token).'.meta')), true, flags: JSON_THROW_ON_ERROR);
        if ($datos['token'] !== $token || $datos['vence'] <= now()->timestamp || $datos['base'] !== DB::connection()->getDatabaseName()) {
            throw new RuntimeException('Solicitud caducada o inválida.');
        }

        return $datos;
    }

    public function subir(UploadedFile $archivo, User $actor): string
    {
        $token = bin2hex(random_bytes(24));
        $ruta = $this->ruta($token);
        File::ensureDirectoryExists(dirname($ruta), 0700);
        $nombre = $archivo->getClientOriginalName();
        $archivo->move(dirname($ruta), $token.'.enc');
        try {
            $this->encolar([
                'token' => $token, 'usuario' => $actor->id, 'nombre' => $nombre,
                'sha' => hash_file('sha256', $ruta.'.enc'), 'bytes' => filesize($ruta.'.enc'),
                'base' => DB::connection()->getDatabaseName(),
            ], 'analizar');
        } catch (Throwable $error) {
            File::delete([$ruta.'.enc', $ruta.'.meta']);
            throw $error;
        }

        return $token;
    }

    /** @return array<string,mixed>|null */
    public function vista(?string $token, User $actor): ?array
    {
        if (! $token || ! is_file($this->ruta($token).'.meta')) {
            return null;
        }
        try {
            $datos = $this->leer($token);
        } catch (Throwable) {
            return null;
        }
        if ($datos['usuario'] !== $actor->id || $datos['operacion'] !== 'analizar' || ! isset($datos['filas'])) {
            return null;
        }

        return $datos;
    }

    public function confirmar(string $token, User $actor): void
    {
        $datos = $this->vista($token, $actor);
        if (! $datos) {
            throw ValidationException::withMessages(['recuperacion' => 'La vista previa caducó o ya fue utilizada. Analiza de nuevo la copia.']);
        }
        $datos['credencial'] = hash_hmac('sha256', $actor->getAuthPassword(), config('app.key'));
        $this->encolar($datos, 'restaurar');
    }

    /** @param array<string,mixed> $datos */
    private function encolar(array $datos, string $operacion): void
    {
        $id = DB::transaction(function () use ($datos, $operacion): int {
            DB::table(GestionRespaldos::CONFIG)->where('id', 1)->lockForUpdate()->firstOrFail();
            if (DB::table(self::HISTORIAL)->whereIn('estado', ['pendiente', 'procesando'])->exists()) {
                throw ValidationException::withMessages(['recuperacion' => 'Espera a que termine la operación actual.']);
            }
            if ($operacion === 'restaurar' && ! DB::table(self::HISTORIAL)->where('id', $datos['id'])
                ->where('estado', 'completado')->where('operacion', 'analizar')->where('archivo', $datos['token'])
                ->update(['estado' => 'confirmado', 'updated_at' => now()])) {
                throw ValidationException::withMessages(['recuperacion' => 'El análisis ya no está disponible.']);
            }
            $datos['id'] = DB::table(self::HISTORIAL)->insertGetId([
                'origen' => 'manual', 'operacion' => $operacion, 'archivo' => $datos['token'],
                'estado' => 'pendiente', 'bytes' => $datos['bytes'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            $datos['operacion'] = $operacion;
            $datos['vence'] = now()->addMinutes(10)->timestamp;
            $this->escribir($datos['token'], $datos);
            $this->auditar($datos, $operacion.'_solicitado');

            return $datos['id'];
        });
        app(GestionRespaldos::class)->bajoDemanda($id);
    }

    /** @param array<string,mixed> $datos */
    private function auditar(array $datos, string $accion): void
    {
        Auditoria::create([
            'modelo' => 'respaldos', 'registro_id' => $datos['id'], 'accion' => $accion,
            'usuario_id' => $datos['usuario'], 'ip_address' => request()->ip(),
            'valores_nuevos' => ['sha256' => $datos['sha'], 'preventivo' => $datos['preventivo'] ?? null],
        ]);
    }

    public function procesar(object $registro, MantenimientoInventario $servicio): bool
    {
        $token = $registro->archivo;
        $restaurar = $registro->operacion === 'restaurar';
        $correcto = false;
        try {
            $datos = $this->leer($token);
            $archivo = $this->ruta($token).'.enc';
            if ($datos['id'] !== $registro->id || $datos['operacion'] !== $registro->operacion || ! hash_equals($datos['sha'], hash_file('sha256', $archivo))) {
                throw new RuntimeException('Archivo o solicitud alterados.');
            }
            $respaldo = app(RespaldoInventario::class);
            $respaldo->inspeccionar($archivo, function (Connection $copia) use ($respaldo, $restaurar, $datos): void {
                $actor = User::findOrFail($datos['usuario']);
                if (! $actor->esSuperadministradorActivo() || $datos['vence'] <= now()->timestamp) {
                    throw new RuntimeException('Autorización inválida.');
                }
                $motor = app(RestaurarDatosInventario::class);
                $destino = DB::connection('migraciones');
                $datos['filas'] = $motor->revisar($copia, $destino);
                if (! $restaurar) {
                    $datos['vence'] = now()->addMinutes(15)->timestamp;
                    $this->escribir($datos['token'], $datos);
                    $this->terminar($datos, 'analisis_completado');

                    return;
                }
                if (! hash_equals($datos['credencial'], hash_hmac('sha256', $actor->getAuthPassword(), config('app.key')))) {
                    throw new RuntimeException('Las credenciales cambiaron.');
                }
                $this->restaurar($datos, $copia, $destino, $motor, $respaldo);
            });
            $correcto = true;
        } catch (Throwable $error) {
            $mensaje = $restaurar ? 'Recuperación interrumpida. Revisa el registro y el respaldo preventivo.' : 'No se pudo validar la clave, la integridad o la compatibilidad del archivo.';
            DB::table(self::HISTORIAL)->where('id', $registro->id)->where('estado', 'procesando')->update([
                'estado' => 'error', 'error' => $mensaje, 'updated_at' => now(),
            ]);
            if (isset($datos) && $datos['id'] === $registro->id) {
                $this->auditar($datos, $registro->operacion.'_fallido');
            }
            if ($restaurar) {
                $servicio->fallo('restaurar', $error);
            } else {
                Log::warning('No se pudo analizar el respaldo.', ['id' => $registro->id, 'error' => $error::class]);
            }
        } finally {
            if (($restaurar || ! $correcto) && preg_match('/^[a-f0-9]{48}$/D', $token)) {
                File::delete([$this->ruta($token).'.enc', $this->ruta($token).'.meta']);
            }
        }

        return $correcto;
    }

    /** @param array<string,mixed> $datos */
    private function terminar(array $datos, string $accion): void
    {
        DB::table(self::HISTORIAL)->where('id', $datos['id'])->update(['estado' => 'completado', 'updated_at' => now()]);
        $this->auditar($datos, $accion);
    }

    /** @param array<string,mixed> $datos */
    private function restaurar(array $datos, Connection $copia, Connection $destino, RestaurarDatosInventario $motor, RespaldoInventario $respaldo): void
    {
        $modo = app()->maintenanceMode();
        if ($modo->active() || $destino->getDatabaseName() !== $datos['base']) {
            throw new RuntimeException('El sistema ya está en mantenimiento o el destino cambió.');
        }
        $modo->activate(['status' => 503, 'retry' => 60, 'recuperacion' => $datos['id']]);
        try {
            if (! $modo->active() || ($modo->data()['recuperacion'] ?? null) !== $datos['id']) {
                throw new RuntimeException('No se pudo activar el mantenimiento.');
            }
            $antes = $motor->estado($destino);
            $preventivo = $respaldo->generar(cifrar: true);
            $datos['preventivo'] = DB::table(self::HISTORIAL)->insertGetId([
                'origen' => 'preventivo', 'operacion' => 'generar', 'archivo' => basename($preventivo),
                'estado' => 'completado', 'bytes' => filesize($preventivo), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->auditar($datos, 'respaldo_preventivo');
            $motor->aplicar($copia, $destino, $antes, fn () => $this->terminar($datos, 'restauracion_completada'));
        } finally {
            if ($modo->active() && ($modo->data()['recuperacion'] ?? null) === $datos['id']) {
                $modo->deactivate();
            }
        }
    }

    public function limpiar(): void
    {
        foreach (glob(storage_path('app/private/recuperacion/*')) ?: [] as $archivo) {
            if (preg_match('/^[a-f0-9]{48}\.(meta|enc)$/D', basename($archivo)) && filemtime($archivo) < now()->subHour()->timestamp) {
                File::delete($archivo);
            }
        }
    }
}
