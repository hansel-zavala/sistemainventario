<?php

namespace Tests\Feature;

use App\Services\Taller\ConsecutivosTaller;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class ConsecutivosTallerMySqlTest extends TestCase
{
    private const PUERTO = 52977;

    public function test_concurrent_registrations_receive_distinct_consecutive_folios_in_mysql(): void
    {
        if (! getenv('INVENTARIO_MYSQL_CONSECUTIVOS_CLAVE')) {
            $this->markTestSkipped('Requiere una instancia MySQL desechable en 127.0.0.1:52977.');
        }

        $admin = DB::build(self::conexion('mysql', 'mysql_consecutivos_admin'));
        $this->assertSame(self::PUERTO, (int) $admin->scalar('SELECT @@port'));
        $this->assertStringContainsString('prueba-consecutivos-52977', $admin->scalar('SELECT @@datadir'));
        $base = 'prueba_consecutivos_'.bin2hex(random_bytes(8));
        $admin->statement("CREATE DATABASE `$base`");

        try {
            DB::build(self::conexion($base, 'mysql_consecutivos_prueba'));
            DB::usingConnection('mysql_consecutivos_prueba', function () use ($base): void {
                $this->prepararTablas();
                foreach ([
                    ConsecutivosTaller::SERVICIO => ['servicios_taller', 'consecutivo', 500, [500, 501]],
                    ConsecutivosTaller::INGRESO => ['ingresos_taller', 'folio', 120, ['T-0120', 'T-0121']],
                    ConsecutivosTaller::PASE_SALIDA => ['pases_salida', 'consecutivo', 250, [250, 251]],
                ] as $serie => [$tabla, $columna, $inicio, $esperado]) {
                    app(ConsecutivosTaller::class)->guardar([$serie => $inicio]);
                    $asignados = Concurrency::driver('process')->run([
                        static fn (): int => self::registrar($base, $serie, $tabla, $columna, 1),
                        static fn (): int => self::registrar($base, $serie, $tabla, $columna, 2),
                    ], timeout: 35);

                    sort($asignados);
                    $this->assertSame([$inicio, $inicio + 1], $asignados, $serie);
                    $this->assertSame($esperado, DB::table($tabla)->orderBy($columna)->pluck($columna)->all(), $serie);
                    $this->assertSame($inicio + 2, app(ConsecutivosTaller::class)->siguientes()[$serie], $serie);
                }
            });
        } finally {
            DB::purge('mysql_consecutivos_prueba');
            $admin->statement("DROP DATABASE `$base`");
        }
    }

    public static function registrar(string $base, string $serie, string $tabla, string $columna, int $trabajador): int
    {
        DB::build(self::conexion($base, 'registro_concurrente'));
        $barrera = DB::build(self::conexion($base, 'barrera_consecutivos'));

        return DB::usingConnection('registro_concurrente', static function () use ($serie, $tabla, $columna, $trabajador, $barrera): int {
            return DB::transaction(static function () use ($serie, $tabla, $columna, $trabajador, $barrera): int {
                $id = DB::table($tabla)->insertGetId([$columna => null]);
                $barrera->table('barrera')->insertOrIgnore(['serie' => $serie, 'trabajador' => $trabajador]);

                $limite = hrtime(true) + 20_000_000_000;
                while ($barrera->table('barrera')->where('serie', $serie)->count() < 2) {
                    if (hrtime(true) >= $limite) {
                        throw new RuntimeException('El segundo registro no llegó a la barrera de concurrencia.');
                    }
                    usleep(20_000);
                }

                $numero = app(ConsecutivosTaller::class)->asignar($serie, $id);
                $folio = $columna === 'folio' ? ConsecutivosTaller::formatear($serie, $numero) : $numero;
                DB::table($tabla)->where('id', $id)->update([$columna => $folio]);

                return $numero;
            }, 3);
        });
    }

    /** @return array<string, mixed> */
    private static function conexion(string $base, string $nombre): array
    {
        return [
            'name' => $nombre,
            'host' => '127.0.0.1',
            'port' => self::PUERTO,
            'database' => $base,
            'username' => 'root',
            'password' => getenv('INVENTARIO_MYSQL_CONSECUTIVOS_CLAVE'),
            'url' => null,
            'unix_socket' => '',
            'options' => [],
        ] + config('database.connections.mysql');
    }

    private function prepararTablas(): void
    {
        Schema::create('ingresos_taller', function (Blueprint $table): void {
            $table->id();
            $table->string('folio', 30)->nullable()->unique();
        });
        foreach (['servicios_taller', 'pases_salida'] as $tabla) {
            Schema::create($tabla, function (Blueprint $table): void {
                $table->id();
            });
        }
        Schema::create('barrera', function (Blueprint $table): void {
            $table->string('serie', 20);
            $table->unsignedTinyInteger('trabajador');
            $table->primary(['serie', 'trabajador']);
        });
        $migracion = require database_path('migrations/2026_12_20_231116_prepare_taller_document_sequences.php');
        $migracion->up();
    }
}
