<?php

namespace App\Services\Administracion\Respaldos;

use App\Services\Administracion\Auditorias\ProteccionAuditorias;
use App\Services\Movimientos\Entradas\EntradasTable;
use App\Services\Movimientos\Prestamos\PrestamosTable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

class RespaldoInventario
{
    public function generar(bool $cifrar = false): string
    {
        return $this->procesar($cifrar, null, false);
    }

    public function recuperar(string $copia, bool $exportar = false): string
    {
        return $this->procesar(false, $copia, $exportar);
    }

    public function inspeccionar(string $copia, callable $revisar): void
    {
        $this->procesar(false, $copia, false, $revisar);
    }

    private function procesar(bool $cifrar, ?string $copia, bool $exportar, ?callable $revisar = null): string
    {
        if (DB::getDefaultConnection() !== 'mysql') {
            throw new RuntimeException('La verificación requiere una conexión MySQL local por TCP.');
        }

        return DB::usingConnection('backup', fn (): string => $this->respaldar($cifrar, $copia, $exportar, $revisar));
    }

    private function respaldar(bool $cifrar, ?string $copia, bool $exportar, ?callable $revisar): string
    {
        $conexion = DB::connection();
        if ($conexion->getDriverName() !== 'mysql' || ! in_array($conexion->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true) || $conexion->getConfig('unix_socket')) {
            throw new RuntimeException('La verificación requiere una conexión MySQL local por TCP.');
        }

        $origen = $conexion->getDatabaseName();
        if (! preg_match('/^[a-zA-Z0-9_]+$/D', $origen) || DB::scalar('SELECT DATABASE()') !== $origen) {
            throw new RuntimeException('Nombre de base de datos no admitido.');
        }

        $directorio = storage_path('app/private/inventario');
        File::ensureDirectoryExists($directorio, 0700);
        $id = bin2hex(random_bytes(12));
        $archivo = $directorio.'/inventario-'.now()->format('Ymd-His').'-'.$id.'.sql';
        $opciones = config('database.inventario_claves').'/.cliente-'.$id.'.cnf';
        $temporal = AccesosMySql::prefijoTemporal($origen).$id;
        $creada = false;

        try {
            $password = addcslashes((string) $conexion->getConfig('password'), "\\\"\n\r\t");
            $contenido = "[client]\npassword=\"$password\"\n";
            if (File::put($opciones, $contenido) !== strlen($contenido) || ! chmod($opciones, 0600)) {
                throw new RuntimeException('No se pudo preparar la conexión privada.');
            }

            $argumentos = [
                '--defaults-file='.$opciones, '--protocol=TCP', '--host='.$conexion->getConfig('host'),
                '--port='.$conexion->getConfig('port'), '--user='.$conexion->getConfig('username'),
                '--default-character-set=utf8mb4', '--ssl-mode=REQUIRED',
            ];

            $cifrado = app(CifradoRespaldo::class);
            if ($copia !== null) {
                [$esperada, $protegida] = $this->descifrar($cifrado, $copia, $archivo.'.part');
            } else {
                $protegida = DB::table('migrations')->where('migration', ProteccionAuditorias::MIGRACION)->exists();
                if ($protegida) {
                    ProteccionAuditorias::verificar();
                }
                $antes = $this->huella($origen);
                $esperada = hash('sha256', serialize($antes));
                $this->ejecutar('mysqldump', [
                    ...$argumentos, '--single-transaction', '--quick', '--skip-events',
                    $protegida ? '--skip-routines' : '--routines',
                    $protegida ? '--skip-triggers' : '--triggers',
                    '--hex-blob', '--no-tablespaces', '--set-gtid-purged=OFF', '--result-file='.$archivo.'.part', $origen,
                ]);
            }
            $hash = hash_file('sha256', $archivo.'.part');
            if (! $hash || ! filesize($archivo.'.part')) {
                throw new RuntimeException('Respaldo vacío o ilegible.');
            }

            if ($copia === null && DB::scalar('SELECT COUNT(*) FROM information_schema.events WHERE event_schema=DATABASE()')) {
                throw new RuntimeException('La restauración de eventos requiere un servidor aislado con el programador deshabilitado.');
            }

            DB::statement("CREATE DATABASE `$temporal`");
            $creada = true;
            $entrada = fopen($archivo.'.part', 'rb');
            if (! $entrada) {
                throw new RuntimeException('No se pudo abrir el respaldo.');
            }

            try {
                $this->ejecutar('mysql', [...$argumentos, '--binary-mode', '--local-infile=0', '--database='.$temporal], $entrada);
            } finally {
                fclose($entrada);
            }

            $restaurada = $this->huella($temporal);
            if ($copia === null && $antes !== $restaurada) {
                $despues = $this->huella($origen);
                if ($antes !== $despues && $restaurada !== $despues) {
                    $cambios = array_keys(array_filter($antes, static fn (array $tabla, string $nombre): bool => $tabla !== ($despues[$nombre] ?? null), ARRAY_FILTER_USE_BOTH));
                    throw new OrigenModificado('El origen cambió durante el respaldo: '.implode(', ', $cambios));
                }
                $esperada = hash('sha256', serialize($despues));
            }
            $diferencias = [];
            foreach ($antes ?? [] as $tabla => $valores) {
                foreach ($valores as $campo => $valor) {
                    if (($restaurada[$tabla][$campo] ?? null) !== $valor) {
                        $diferencias[] = $tabla.'.'.$campo;
                    }
                }
            }
            if ($esperada !== hash('sha256', serialize($restaurada)) || $hash !== hash_file('sha256', $archivo.'.part')) {
                throw new RuntimeException('La restauración no coincide con el origen: '.implode(', ', $diferencias));
            }
            if ($copia !== null) {
                $this->probarAplicacion($temporal, $revisar);
                if (! $exportar) {
                    return $copia;
                }
            }

            // El perfil de respaldo no puede crear triggers con el registro binario activo.
            if ($protegida) {
                if ($copia === null) {
                    ProteccionAuditorias::verificar();
                }
                $sql = ProteccionAuditorias::sqlRespaldo();
                if (File::append($archivo.'.part', $sql) !== strlen($sql)
                    || file_get_contents($archivo.'.part', false, null, -strlen($sql)) !== $sql) {
                    throw new RuntimeException('No se pudieron incluir las protecciones de auditoría.');
                }
                $hash = hash_file('sha256', $archivo.'.part');
                if (! $hash) {
                    throw new RuntimeException('No se pudo verificar la suma del respaldo final.');
                }
            }
            if ($cifrar) {
                $destino = $archivo.'.enc';
                $cifrado->cifrar($archivo.'.part', $destino.'.part', $esperada);
                if ($cifrado->verificar($destino.'.part') !== $esperada || ! rename($destino.'.part', $destino)) {
                    throw new RuntimeException('No se pudo publicar el respaldo cifrado.');
                }

                return $destino;
            }
            $suma = $hash.'  '.basename($archivo).PHP_EOL;
            if (File::put($archivo.'.sha256', $suma) !== strlen($suma) || ! rename($archivo.'.part', $archivo)) {
                throw new RuntimeException('No se pudo publicar el respaldo verificado.');
            }

            return $archivo;
        } finally {
            $temporales = [$opciones, $archivo.'.part', $archivo.'.enc.part'];
            File::delete($temporales);
            if (! is_file($archivo)) {
                File::delete($archivo.'.sha256');
            }
            if ($creada) {
                DB::statement("DROP DATABASE `$temporal`");
            }
            if (array_filter($temporales, 'file_exists')) {
                throw new RuntimeException('Revise los archivos privados temporales que no pudieron eliminarse.');
            }
        }
    }

    /** @return array{string, bool} */
    private function descifrar(CifradoRespaldo $cifrado, string $copia, string $destino): array
    {
        $salida = fopen($destino, 'x+b');
        try {
            $esperada = $cifrado->verificar($copia, $salida);
            $sql = ProteccionAuditorias::sqlRespaldo();
            $inicio = ftell($salida) - strlen($sql);
            $protegida = $inicio >= 0 && fseek($salida, $inicio) === 0 && fread($salida, strlen($sql)) === $sql;
            if ($protegida && ! ftruncate($salida, $inicio)) {
                throw new RuntimeException('No se pudo aislar el SQL administrativo.');
            }

            return [$esperada, $protegida];
        } finally {
            fclose($salida);
        }
    }

    private function probarAplicacion(string $temporal, ?callable $revisar): void
    {
        DB::build(['name' => $temporal, 'database' => $temporal] + DB::connection()->getConfig());
        try {
            DB::usingConnection($temporal, function () use ($temporal): void {
                if (DB::scalar('SELECT DATABASE()') !== $temporal) {
                    throw new RuntimeException('La prueba requiere una restauración aislada.');
                }
                $diagnostico = app(DiagnosticoInventario::class);
                if (array_sum(array_column($diagnostico->revisarDatos(), 'total')) || array_sum($diagnostico->revisarClaves())) {
                    throw new RuntimeException('La copia contiene inconsistencias críticas.');
                }
                app(PrestamosTable::class)->query(['filtroEstado' => 'vencido'])->limit(5)->get();
                app(EntradasTable::class)->query([])->limit(5)->get();
            });
            if ($revisar !== null) {
                DB::usingConnection('mysql', fn () => $revisar(DB::connection($temporal)));
            }
        } finally {
            DB::purge($temporal);
        }
    }

    /** @return array<string, mixed> */
    private function huella(string $esquema): array
    {
        $tablas = DB::select("SELECT table_name AS nombre FROM information_schema.tables WHERE table_schema=? AND table_type='BASE TABLE' ORDER BY table_name", [$esquema]);
        if (! $tablas) {
            throw new RuntimeException('No hay tablas para verificar.');
        }

        $huella = [];
        foreach ($tablas as $tabla) {
            $nombre = '`'.$esquema.'`.`'.str_replace('`', '``', $tabla->nombre).'`';
            $checksum = DB::selectOne("CHECKSUM TABLE $nombre EXTENDED")->Checksum ?? null;
            if ($checksum === null) {
                throw new RuntimeException('No se pudo verificar la tabla '.$tabla->nombre);
            }
            $estructura = DB::selectOne("SHOW CREATE TABLE $nombre")->{'Create Table'};
            // MySQL puede explicitar el juego de caracteres implícito en la intercalación al restaurar.
            $huella[$tabla->nombre] = [
                'estructura' => preg_replace('/^(  `[^`]+` \w+(?:\([\d,]+\))?) CHARACTER SET (\w+) COLLATE \2_/m', '$1 COLLATE $2_', $estructura),
                'filas' => DB::scalar("SELECT COUNT(*) FROM $nombre"),
                'checksum' => $checksum,
            ];
        }

        foreach (['triggers' => 'trigger', 'routines' => 'routine', 'views' => 'table'] as $tabla => $tipo) {
            $objetos = DB::select("SELECT {$tipo}_name AS nombre FROM information_schema.$tabla WHERE {$tipo}_schema=? ORDER BY nombre", [$esquema]);
            $nombres = array_column($objetos, 'nombre');
            $huella['objetos'][$tabla] = $tabla === 'routines'
                ? array_values(array_diff($nombres, [ProteccionAuditorias::PROCEDIMIENTO]))
                : $nombres;
        }

        return $huella;
    }

    /**
     * @param  list<string>  $argumentos
     * @param  resource|null  $entrada
     */
    private function ejecutar(string $cliente, array $argumentos, mixed $entrada = null): void
    {
        $ruta = 'C:/Program Files/MySQL/MySQL Server 8.0/bin/'.$cliente.'.exe';
        $binario = PHP_OS_FAMILY === 'Windows' && is_file($ruta) ? $ruta : $cliente;
        $proceso = new Process([$binario, ...$argumentos], null, ['MYSQL_PWD' => false, 'MYSQL_TEST_LOGIN_FILE' => storage_path('app/private/inventario/.no-login')], $entrada, 600);
        if ($proceso->run() !== 0) {
            $detalle = $proceso->getErrorOutput();
            preg_match('/(?:ERROR |Error: |Got error: |\()(\d{4})/i', $detalle, $error);
            preg_match('/SHOW (?:EVENTS|TRIGGERS|CREATE PROCEDURE|CREATE FUNCTION)|LOCK TABLES|PROCESS|RELOAD|access denied/i', $detalle, $operacion);
            throw new RuntimeException('Falló '.$cliente.' (código '.($error[1] ?? $proceso->getExitCode()).') '.($operacion[0] ?? ''));
        }
    }
}
