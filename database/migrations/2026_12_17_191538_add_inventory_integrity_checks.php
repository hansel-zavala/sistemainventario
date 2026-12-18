<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const RESTRICCIONES = [
        'insumos' => [
            'chk_insumos_existencias' => 'cantidad_actual >= 0 AND stock_minimo >= 0',
        ],
        'herramientas' => [
            'chk_herramientas_existencias' => 'cantidad_actual >= 0 AND stock_minimo >= 0',
            'chk_herramientas_control' => "tipo_control IN ('individual', 'cantidad')",
        ],
        'tintas' => [
            'chk_tintas_existencias' => 'botellas_completas >= 0 AND stock_minimo_botellas >= 0',
            'chk_tintas_porcentaje' => 'porcentaje_botella_abierta BETWEEN 0 AND 100',
        ],
        'recarga_tinta_detalles' => [
            'chk_recargas_porcentajes' => 'porcentaje_antes BETWEEN 0 AND 100 AND porcentaje_agregado > 0
                AND porcentaje_despues BETWEEN 0 AND 100 AND porcentaje_despues = porcentaje_antes + porcentaje_agregado',
        ],
        'movimientos_inventario' => [
            'chk_movimientos_tipo' => "tipo IN ('apertura', 'entrada', 'salida')",
        ],
        'movimiento_inventario_detalles' => [
            'chk_movimientos_articulo' => "tipo_item IN ('herramienta', 'insumo', 'tinta')",
            // La apertura puede registrar saldo cero. El tipo de operación está en la cabecera.
            'chk_movimientos_saldo' => 'existencia_anterior >= 0 AND existencia_posterior >= 0
                AND cantidad = ABS(existencia_posterior - existencia_anterior)
                AND (cantidad > 0 OR existencia_anterior = 0)',
        ],
        'prestamos' => [
            'chk_prestamos_fechas' => 'fecha_prevista_devolucion >= fecha_prestamo',
            'chk_prestamos_estado' => "estado IN ('pendiente_firma', 'activo', 'completado', 'cancelado')",
        ],
        'prestamo_detalles' => [
            'chk_prestamos_cantidades' => 'cantidad_prestada > 0 AND cantidad_devuelta BETWEEN 0 AND cantidad_prestada',
            'chk_prestamos_detalle_estado' => "(estado = 'prestado' AND cantidad_devuelta < cantidad_prestada)
                OR (estado = 'devuelto' AND cantidad_devuelta = cantidad_prestada)
                OR (estado = 'cancelado' AND cantidad_devuelta = 0)",
        ],
        'prestamo_devoluciones' => [
            'chk_devoluciones_cantidad' => 'cantidad > 0',
        ],
        'ingresos_taller' => [
            'chk_ingresos_condicion' => "condicion_equipo IS NULL OR condicion_equipo IN ('Nuevo', 'Usado')",
            'chk_ingresos_estado_fisico' => "estado_fisico IS NULL OR estado_fisico IN ('Excelente', 'Bueno', 'Regular', 'Malo')",
            'chk_ingresos_respaldo' => 'autoriza_respaldo IS NULL OR autoriza_respaldo IN (0, 1)',
        ],
        'servicios_taller' => [
            'chk_servicios_fechas' => 'recepcion_en IS NULL OR recepcion_en >= entrega_en',
        ],
    ];

    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        $version = DB::scalar('SELECT VERSION()');
        if (DB::connection()->getDriverName() !== 'mysql' || str_contains($version, 'MariaDB') || version_compare($version, '8.0.16', '<')) {
            throw new RuntimeException('Las restricciones requieren MySQL 8.0.16 o posterior.');
        }

        foreach (self::RESTRICCIONES as $tabla => $reglas) {
            foreach ($reglas as $nombre => $condicion) {
                if (DB::scalar("SELECT EXISTS(SELECT 1 FROM `$tabla` WHERE NOT ($condicion))")) {
                    throw new RuntimeException("Hay registros incompatibles con $nombre en $tabla. No se modificó el esquema.");
                }
            }
        }

        $aplicadas = [];
        try {
            foreach (self::RESTRICCIONES as $tabla => $reglas) {
                $clausulas = [];
                foreach ($reglas as $nombre => $condicion) {
                    $clausulas[] = "ADD CONSTRAINT `$nombre` CHECK ($condicion)";
                }
                DB::statement("ALTER TABLE `$tabla` ".implode(', ', $clausulas));
                $aplicadas[] = $tabla;
            }
        } catch (Throwable $error) {
            // Cada ALTER confirma su propia transacción en MySQL.
            $this->retirar($aplicadas);
            throw $error;
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $this->retirar(array_keys(self::RESTRICCIONES));
        }
    }

    /** @param list<string> $tablas */
    private function retirar(array $tablas): void
    {
        foreach (array_reverse($tablas) as $tabla) {
            $nombres = array_keys(self::RESTRICCIONES[$tabla]);
            $clausulas = array_map(static fn (string $nombre): string => "DROP CHECK `$nombre`", $nombres);
            DB::statement("ALTER TABLE `$tabla` ".implode(', ', $clausulas));
        }
    }
};
