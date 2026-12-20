<?php

namespace Tests\Feature;

use App\Services\Administracion\Respaldos\AccesosMySql;
use App\Services\Compartido\RangoFechas;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RendimientoInventarioMySqlTest extends TestCase
{
    private const DATOS = [
        'auditorias' => ['modelo, accion, created_at', "'autenticacion','login',fecha", 'created_at'],
        'prestamos' => ['departamento_destino_id, persona_recibe, fecha_prestamo, fecha_prevista_devolucion, registrado_por, estado', "1,'Responsable',fecha,fecha + INTERVAL 1 DAY,1,IF(n%10=0,'activo','completado')", 'fecha_prestamo'],
        'movimientos_inventario' => ['tipo, fecha_movimiento, registrado_por', "IF(n%3=0,'entrada','salida'),fecha,1", 'fecha_movimiento'],
        'recargas_tinta' => ['equipo_id, realizado_por, created_at', '1,1,fecha', 'created_at'],
        'ingresos_taller' => ['borrador_token, tecnico_id, tecnico_nombre, fecha_ingreso', "UUID(),1,'Tecnico',fecha", 'fecha_ingreso'],
        'servicios_taller' => ['token, departamento, usuario, entrega_en, trabajo_realizado, tecnico_asignado', "UUID(),'TI','Ana',fecha,'Revision','Tecnico'", 'entrega_en'],
        'notifications' => ['id, type, notifiable_type, notifiable_id, data, created_at', "UUID(),IF(n%37=0,'alerta:prestamos','operacion'),'User',n%10,'{}',fecha", 'created_at'],
    ];

    public function test_compara_planes_resultados_y_escrituras_en_una_copia_aislada(): void
    {
        if (getenv('INVENTARIO_PRUEBAS_MYSQL') !== '1') {
            $this->markTestSkipped('Requiere MySQL local y el perfil de respaldo.');
        }

        Artisan::all();
        $respaldo = DB::connection('backup');
        $origen = $respaldo->getDatabaseName();
        $this->assertMatchesRegularExpression('/^[a-zA-Z0-9_]+$/D', $origen);
        $this->assertSame('inventario_backup@127.0.0.1', $respaldo->scalar('SELECT CURRENT_USER()'));
        $copia = AccesosMySql::prefijoTemporal($origen).bin2hex(random_bytes(12));
        $respaldo->statement("CREATE DATABASE `$copia`");
        try {
            DB::build(['name' => $copia, 'database' => $copia] + $respaldo->getConfig());
            DB::usingConnection($copia, function () use ($copia, $origen): void {
                $this->assertSame($copia, DB::scalar('SELECT DATABASE()'));
                DB::statement('CREATE TABLE digitos (n INT PRIMARY KEY)');
                DB::statement('INSERT INTO digitos VALUES (0),(1),(2),(3),(4),(5),(6),(7),(8),(9)');
                DB::statement("CREATE TABLE muestra AS SELECT n, DATE_ADD('2025-01-01', INTERVAL n HOUR) AS fecha
                    FROM (SELECT a.n + 10*b.n + 100*c.n + 1000*d.n AS n
                        FROM digitos a CROSS JOIN digitos b CROSS JOIN digitos c CROSS JOIN digitos d) datos ORDER BY n");
                $insertar = [];
                foreach (self::DATOS as $tabla => [$columnas, $valores]) {
                    DB::statement("CREATE TABLE `$tabla` LIKE `$origen`.`$tabla`");
                    $insertar[$tabla] = "INSERT INTO `$tabla` ($columnas) SELECT $valores FROM muestra";
                    DB::statement($insertar[$tabla]);
                }
                $migracion = require database_path('migrations/2026_12_17_201038_optimize_inventory_query_indexes.php');
                if (DB::select("SHOW INDEX FROM auditorias WHERE Key_name = 'idx_auditorias_fecha'")) {
                    $migracion->down();
                }

                $indices = 'SELECT table_name, index_name AS nombre, seq_in_index, column_name FROM information_schema.statistics
                    WHERE table_schema = DATABASE() ORDER BY table_name, index_name, seq_in_index';
                $originales = DB::select($indices);
                $antes = $this->medir($insertar, false);
                $migracion->up();
                $nombres = array_column(DB::select($indices), 'nombre');
                foreach (['idx_auditorias_fecha', 'idx_prestamos_estado_vencimiento', 'idx_prestamos_fecha',
                    'idx_movimientos_tipo_fecha', 'idx_recargas_fecha', 'idx_ingresos_fecha',
                    'idx_servicios_entrega', 'idx_notificaciones_tipo'] as $indice) {
                    $this->assertContains($indice, $nombres);
                }
                $despues = $this->medir($insertar, true);
                foreach ($antes as $nombre => $datos) {
                    $this->assertSame($datos['hash'], $despues[$nombre]['hash'], $nombre);
                    fwrite(STDERR, $nombre.' '.json_encode([$datos, $despues[$nombre]]).PHP_EOL);
                }
                $migracion->down();
                $this->assertEquals($originales, DB::select($indices));
            });
        } finally {
            DB::purge($copia);
            $respaldo->statement("DROP DATABASE `$copia`");
        }
    }

    /**
     * @param  array<string,string>  $insertar
     * @return array<string,array<string,mixed>>
     */
    private function medir(array $insertar, bool $optimizado): array
    {
        $resultados = [];
        foreach (self::DATOS as $tabla => [, , $fecha]) {
            DB::select("ANALYZE TABLE `$tabla`");
            $consulta = DB::table($tabla);
            if ($tabla === 'notifications') {
                $consulta->where('notifiable_type', 'User')->where('notifiable_id', 1)
                    ->whereIn('type', ['alerta:prestamos', 'alerta:insumos'])->latest();
            } else {
                if ($tabla === 'movimientos_inventario') {
                    $consulta->where('tipo', 'entrada');
                }
                if ($optimizado) {
                    RangoFechas::aplicar($consulta, $fecha, ['desde' => '2025-06-01', 'hasta' => '2025-06-07']);
                } else {
                    $consulta->whereDate($fecha, '>=', '2025-06-01')->whereDate($fecha, '<=', '2025-06-07');
                }
                $consulta->latest($fecha)->latest('id')->limit(25);
            }
            $resultados[$tabla] = $this->leer($consulta->toRawSql());
            $resultados[$tabla]['insert_ms'] = $this->mediana(function () use ($insertar, $tabla): void {
                DB::beginTransaction();
                try {
                    DB::statement($insertar[$tabla].' WHERE n < 200');
                } finally {
                    DB::rollBack();
                }
            });
        }
        $resultados['vencidos'] = $this->leer("SELECT id, fecha_prevista_devolucion FROM prestamos
            WHERE estado='activo' AND fecha_prevista_devolucion < '2025-06-01' ORDER BY fecha_prestamo DESC, id DESC");

        return $resultados;
    }

    /** @return array<string,mixed> */
    private function leer(string $sql): array
    {
        $plan = DB::selectOne('EXPLAIN '.$sql);
        $analisis = DB::scalar('EXPLAIN ANALYZE '.$sql);
        $this->assertStringContainsString('actual time=', $analisis);
        $filas = DB::select($sql);
        $this->assertNotEmpty($filas);

        return [
            'hash' => hash('sha256', serialize($filas)),
            'indice' => $plan->key,
            'filas' => $plan->rows,
            'ms' => $this->mediana(fn () => DB::select($sql)),
        ];
    }

    private function mediana(callable $operacion): float
    {
        $tiempos = [];
        for ($i = 0; $i < 5; $i++) {
            $inicio = hrtime(true);
            $operacion();
            $tiempos[] = (hrtime(true) - $inicio) / 1e6;
        }
        sort($tiempos);

        return round($tiempos[2], 2);
    }
}
