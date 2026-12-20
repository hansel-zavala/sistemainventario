<?php

namespace Tests\Feature;

use App\Services\Administracion\Respaldos\AccesosMySql;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class IntegridadReferencialMySqlTest extends TestCase
{
    private const TABLAS = [
        'movimiento_inventario_detalles', 'prestamo_detalles', 'recarga_tinta_detalles',
        'ingresos_taller', 'servicios_taller', 'diagnosticos_taller', 'pases_salida', 'auditorias', 'report_histories',
    ];

    public function test_protege_referencias_y_revierte_sin_perder_el_historial(): void
    {
        if (getenv('INVENTARIO_PRUEBAS_MYSQL') !== '1') {
            $this->markTestSkipped('Requiere MySQL local y el perfil de respaldo.');
        }

        Artisan::all();
        $respaldo = DB::connection('backup');
        $this->assertSame('inventario_backup@127.0.0.1', $respaldo->scalar('SELECT CURRENT_USER()'));
        $copia = AccesosMySql::prefijoTemporal($respaldo->getDatabaseName()).bin2hex(random_bytes(12));
        $respaldo->statement("CREATE DATABASE `$copia`");
        try {
            DB::build(['name' => $copia, 'database' => $copia] + $respaldo->getConfig());
            DB::usingConnection($copia, function () use ($respaldo, $copia): void {
                $this->assertSame($copia, DB::scalar('SELECT DATABASE()'));
                $this->copiarTablas($respaldo);
                $migracion = require database_path('migrations/2026_12_17_192725_protect_inventory_history_references.php');
                if (DB::connection()->getSchemaBuilder()->hasColumn('movimiento_inventario_detalles', 'insumo_referencia_id')) {
                    $migracion->down();
                }

                $originales = $this->relaciones();
                $this->assertSame(3, count(array_keys($originales, 'CASCADE')));
                $filas = $this->filas();
                $migracion->up();
                $this->assertSame($filas, $this->filas());
                $protegidas = $this->relaciones();
                $this->assertCount(count($originales) + 3, $protegidas);
                $this->assertSame(['RESTRICT'], array_values(array_unique($protegidas)));
                $this->comprobarDetalles();
                $finales = $this->filas();
                $migracion->down();
                $this->assertSame($originales, $this->relaciones());
                $this->assertSame($finales, $this->filas());

                DB::table('prestamo_detalles')->insert(['prestamo_id' => 0]);
                try {
                    $migracion->up();
                    $this->fail('Se aceptó un préstamo sin artículo.');
                } catch (RuntimeException $error) {
                    $this->assertStringContainsString('exactamente un equipo o una herramienta', $error->getMessage());
                    $this->assertSame($originales, $this->relaciones());
                }
            });
        } finally {
            DB::purge($copia);
            $respaldo->statement("DROP DATABASE `$copia`");
        }
    }

    private function copiarTablas(Connection $respaldo): void
    {
        $origen = $respaldo->getDatabaseName();
        $this->assertMatchesRegularExpression('/^[a-zA-Z0-9_]+$/D', $origen);
        foreach (['movimientos_inventario', 'prestamos', 'recargas_tinta', 'insumos', 'herramientas', 'tintas',
            'users', 'equipos', 'equipos_taller', 'categorias', 'departamentos'] as $tabla) {
            DB::statement("CREATE TABLE `$tabla` (id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB");
            DB::statement("INSERT INTO `$tabla` SELECT id FROM `$origen`.`$tabla`");
            DB::table($tabla)->insertOrIgnore(['id' => 0]);
        }

        foreach (self::TABLAS as $tabla) {
            $sql = $respaldo->selectOne("SHOW CREATE TABLE `$tabla`")->{'Create Table'};
            DB::statement($sql);
            DB::statement("INSERT INTO `$tabla` SELECT * FROM `$origen`.`$tabla`");
        }
    }

    /** @return array<string, string> */
    private function relaciones(): array
    {
        return DB::table('information_schema.referential_constraints')
            ->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')->orderBy('CONSTRAINT_NAME')
            ->pluck('DELETE_RULE', 'CONSTRAINT_NAME')->all();
    }

    /** @return list<int> */
    private function filas(): array
    {
        return array_map(static fn (string $tabla): int => DB::table($tabla)->count(), self::TABLAS);
    }

    private function comprobarDetalles(): void
    {
        $prestamo = ['prestamo_id' => 0];
        foreach (['equipo_id', 'herramienta_id'] as $campo) {
            $this->assertTrue(DB::table('prestamo_detalles')->insert($prestamo + [$campo => 0]));
        }
        $this->rechazar('prestamo_detalles', $prestamo, 3819);
        $this->rechazar('prestamo_detalles', $prestamo + ['equipo_id' => 0, 'herramienta_id' => 0], 3819);

        foreach (['insumo', 'herramienta', 'tinta'] as $tipo) {
            $detalle = ['movimiento_inventario_id' => 0, 'tipo_item' => $tipo, 'cantidad' => 1, 'existencia_anterior' => 0, 'existencia_posterior' => 1];
            $this->assertTrue(DB::table('movimiento_inventario_detalles')->insert($detalle + ['item_id' => 0]));
            $this->rechazar('movimiento_inventario_detalles', $detalle + ['item_id' => PHP_INT_MAX], 1216, 1452);
        }
    }

    /** @param array<string, int|string> $datos */
    private function rechazar(string $tabla, array $datos, int ...$codigos): void
    {
        try {
            DB::table($tabla)->insert($datos);
            $this->fail("Se aceptó una referencia inválida en $tabla.");
        } catch (QueryException $error) {
            $this->assertContains($error->errorInfo[1], $codigos, $tabla);
        }
    }
}
