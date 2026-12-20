<?php

namespace App\Services\Administracion\Respaldos;

use DateTimeImmutable;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

class MantenimientoInventario
{
    private ?string $ultimoLocal = null;

    public function ultimoLocal(): ?string
    {
        return $this->ultimoLocal;
    }

    public function __construct(private RespaldoInventario $respaldo) {}

    public function diario(): string
    {
        $this->ultimoLocal = null;
        $archivo = retry(
            [2000, 5000],
            fn (): string => $this->respaldo->generar(cifrar: true),
            when: static fn (Throwable $error): bool => $error instanceof OrigenModificado,
        );
        $this->ultimoLocal = $archivo;
        $this->rotar(dirname($archivo), basename($archivo));
        $externo = $this->externo();
        if ($externo !== null) {
            File::ensureDirectoryExists($externo, 0700);
            $destino = $externo.'/'.basename($archivo);
            $temporal = $destino.'.part';
            try {
                if (! copy($archivo, $temporal) || hash_file('sha256', $archivo) !== hash_file('sha256', $temporal)
                    || ! rename($temporal, $destino)) {
                    throw new RuntimeException('No se pudo verificar la copia externa.');
                }
            } finally {
                File::delete($temporal);
            }
            $this->rotar($externo, basename($archivo));
        } else {
            Log::warning('Respaldo local sin destino externo configurado.');
        }

        return $archivo;
    }

    private function externo(): ?string
    {
        $ruta = config('database.respaldo_externo');
        if (! $ruta) {
            return null;
        }
        $raiz = config('database.validar_carpeta_respaldo') ? app(CarpetasRespaldo::class)->validar($ruta) : realpath($ruta);
        if (! $raiz || ! is_dir($raiz) || str_starts_with(strtolower($raiz.DIRECTORY_SEPARATOR), strtolower(base_path().DIRECTORY_SEPARATOR))) {
            throw new RuntimeException('El destino externo debe estar montado fuera del proyecto.');
        }

        $destino = $raiz.'/'.AccesosMySql::prefijoTemporal(config('database.connections.mysql.database'));
        if (is_link($destino) || (is_dir($destino) && dirname(realpath($destino)) !== $raiz)) {
            throw new RuntimeException('Directorio externo no permitido.');
        }

        return $destino;
    }

    public function verificar(?string $nombre = null, bool $exportar = false, bool $externo = false): string
    {
        $ruta = $externo ? $this->externo() : storage_path('app/private/inventario');
        if (! $ruta) {
            throw new RuntimeException('Configure el destino externo.');
        }
        $copias = $this->copias($ruta);
        $nombre ??= array_key_first($copias);
        if (! isset($copias[$nombre])) {
            throw new RuntimeException('No se encontró el respaldo cifrado solicitado.');
        }

        return $this->respaldo->recuperar($ruta.'/'.$nombre, $exportar);
    }

    /** @return array<string, DateTimeImmutable> */
    public function copias(string $ruta): array
    {
        $copias = [];
        if (! is_dir($ruta)) {
            return [];
        }
        foreach (File::files($ruta) as $archivo) {
            $nombre = $archivo->getFilename();
            if ($archivo->isLink() || ! preg_match('/^inventario-(\d{8}-\d{6})-[a-f0-9]{24}\.sql\.enc$/D', $nombre, $partes)) {
                continue;
            }
            $fecha = DateTimeImmutable::createFromFormat('!Ymd-His', $partes[1]);
            if ($fecha && $fecha->format('Ymd-His') === $partes[1]) {
                $copias[$nombre] = $fecha;
            }
        }
        krsort($copias);

        return $copias;
    }

    private function rotar(string $ruta, string $actual): void
    {
        $periodos = [];
        $copias = $this->copias($ruta);
        if (! isset($copias[$actual])) {
            throw new RuntimeException('No se encontró la nueva copia para iniciar la rotación.');
        }
        $protegidos = [];
        if (realpath($ruta) === realpath(storage_path('app/private/inventario')) && Schema::hasTable(GestionRespaldos::HISTORIAL)) {
            $protegidos = DB::table(GestionRespaldos::HISTORIAL)->where('origen', 'preventivo')
                ->where('created_at', '>=', now()->subDays(7))->pluck('archivo')->all();
        }
        foreach ([$actual => $copias[$actual]] + $copias as $nombre => $fecha) {
            if (in_array($nombre, $protegidos, true)) {
                continue;
            }
            $conservar = false;
            foreach (['Ymd' => 7, 'o-W' => 4, 'Ym' => 3] as $formato => $limite) {
                $grupo = $fecha->format($formato);
                if (! isset($periodos[$formato][$grupo]) && count($periodos[$formato] ?? []) < $limite) {
                    $periodos[$formato][$grupo] = true;
                    $conservar = true;
                }
            }
            if (! $conservar && ! File::delete($ruta.'/'.$nombre)) {
                throw new RuntimeException('No se pudo rotar un respaldo antiguo.');
            }
        }
    }

    public function crecimiento(): void
    {
        $tablas = DB::connection('lectura')->select("SELECT table_name AS nombre, table_rows AS filas_estimadas,
            data_length + index_length AS bytes FROM information_schema.tables
            WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY table_name");
        Log::info('Tamaño diario de tablas de inventario', ['tablas' => $tablas]);
    }

    public function fallo(string $tarea, Throwable $error): void
    {
        $aviso = 'Falló la tarea de inventario '.$tarea.'. Revise el registro de mantenimiento.';
        Log::critical($aviso, [
            'excepcion' => $error::class,
            'archivo' => basename($error->getFile()),
            'linea' => $error->getLine(),
            'cambios' => $error instanceof OrigenModificado ? $error->getMessage() : null,
        ]);
        if ($correo = config('database.respaldo_alerta')) {
            try {
                Mail::raw($aviso, fn (Message $mensaje) => $mensaje->to($correo)->subject('Error de mantenimiento de inventario'));
            } catch (Throwable $fallo) {
                Log::error('No se pudo enviar la alerta de mantenimiento.', ['excepcion' => $fallo::class]);
            }
        }
    }
}
