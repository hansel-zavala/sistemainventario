<?php

namespace Tests\Feature;

use App\Services\Administracion\Respaldos\AccesosMySql;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class RestriccionesInventarioMySqlTest extends TestCase
{
    private const TABLAS = [
        'insumos', 'herramientas', 'tintas', 'recarga_tinta_detalles', 'movimientos_inventario',
        'movimiento_inventario_detalles', 'prestamos', 'prestamo_detalles', 'prestamo_devoluciones',
        'ingresos_taller', 'servicios_taller',
    ];

    public function test_aplica_y_revierte_las_restricciones_en_una_copia_aislada(): void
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
                foreach (self::TABLAS as $tabla) {
                    DB::statement("CREATE TABLE `$tabla` LIKE `$origen`.`$tabla`");
                    DB::statement("INSERT INTO `$tabla` SELECT * FROM `$origen`.`$tabla`");
                }
                foreach ($this->restricciones() as $regla) {
                    $nombre = str_replace('`', '``', $regla->nombre);
                    $this->assertContains($regla->tabla, self::TABLAS);
                    DB::statement("ALTER TABLE `$regla->tabla` DROP CHECK `$nombre`");
                }

                $migracion = require database_path('migrations/2026_12_17_191538_add_inventory_integrity_checks.php');
                $migracion->up();
                $this->assertCount(18, $this->restricciones());
                $this->comprobarEscrituras();
                $migracion->down();
                $this->assertSame([], $this->restricciones());

                DB::table('prestamo_devoluciones')->insert(['prestamo_detalle_id' => 1, 'cantidad' => -1, 'fecha_devolucion' => now(), 'recibido_por' => 1]);
                try {
                    $migracion->up();
                    $this->fail('La migración aceptó una devolución negativa.');
                } catch (RuntimeException $error) {
                    $this->assertStringContainsString('chk_devoluciones_cantidad', $error->getMessage());
                    $this->assertSame([], $this->restricciones());
                }
            });
        } finally {
            DB::purge($copia);
            $respaldo->statement("DROP DATABASE `$copia`");
        }
    }

    /** @return list<object> */
    private function restricciones(): array
    {
        return DB::select("SELECT table_name AS tabla, constraint_name AS nombre FROM information_schema.table_constraints
            WHERE table_schema = DATABASE() AND constraint_type = 'CHECK' AND enforced = 'YES'");
    }

    private function comprobarEscrituras(): void
    {
        $insumo = ['nombre' => 'Prueba', 'categoria_id' => 1, 'marca_id' => 1, 'unidad_medida_id' => 1, 'creado_por' => 1];
        $movimiento = ['movimiento_inventario_id' => 1, 'tipo_item' => 'insumo', 'item_id' => 1, 'existencia_anterior' => 0];
        $servicio = ['token' => fake()->uuid(), 'departamento' => 'TI', 'usuario' => 'Prueba', 'entrega_en' => '2026-01-01 10:00:00',
            'trabajo_realizado' => 'Prueba', 'tecnico_asignado' => 'Prueba'];
        $this->assertTrue(DB::table('movimiento_inventario_detalles')->insert($movimiento + ['cantidad' => 0, 'existencia_posterior' => 0]));
        $this->assertTrue(DB::table('prestamo_detalles')->insert(['prestamo_id' => 1, 'equipo_id' => 1, 'estado' => 'cancelado']));
        $this->assertTrue(DB::table('prestamo_detalles')->insert(['prestamo_id' => 1, 'herramienta_id' => 1, 'cantidad_prestada' => 1, 'cantidad_devuelta' => 0.5]));

        foreach ([
            ['insumos', $insumo + ['cantidad_actual' => -0.01]],
            ['herramientas', $insumo + ['tipo_control' => 'cantidad', 'stock_minimo' => -1]],
            ['tintas', ['nombre' => 'Prueba', 'color' => 'Negro', 'creado_por' => 1, 'porcentaje_botella_abierta' => 100.01]],
            ['movimiento_inventario_detalles', $movimiento + ['cantidad' => 2, 'existencia_posterior' => 1]],
            ['prestamo_detalles', ['prestamo_id' => 1, 'equipo_id' => 1, 'cantidad_prestada' => 0]],
            ['prestamo_detalles', ['prestamo_id' => 1, 'equipo_id' => 1, 'cantidad_devuelta' => 2]],
            ['prestamo_devoluciones', ['prestamo_detalle_id' => 1, 'cantidad' => 0, 'fecha_devolucion' => now(), 'recibido_por' => 1]],
            ['recarga_tinta_detalles', ['recarga_tinta_id' => 1, 'tinta_id' => 1, 'porcentaje_antes' => 10, 'porcentaje_agregado' => 20, 'porcentaje_despues' => 31]],
            ['servicios_taller', $servicio + ['recepcion_en' => '2026-01-01 09:59:00']],
        ] as [$tabla, $datos]) {
            try {
                DB::table($tabla)->insert($datos);
                $this->fail("Se aceptaron datos inválidos en $tabla.");
            } catch (QueryException $error) {
                $this->assertSame(3819, $error->errorInfo[1], $tabla);
            }
        }
    }
}
