<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const INDICES = [
        'auditorias' => ['idx_auditorias_fecha' => 'created_at'],
        'prestamos' => [
            'idx_prestamos_estado_vencimiento' => 'estado, fecha_prevista_devolucion',
            'idx_prestamos_fecha' => 'fecha_prestamo',
        ],
        'movimientos_inventario' => ['idx_movimientos_tipo_fecha' => 'tipo, fecha_movimiento'],
        'recargas_tinta' => ['idx_recargas_fecha' => 'created_at'],
        'ingresos_taller' => ['idx_ingresos_fecha' => 'fecha_ingreso'],
        'servicios_taller' => ['idx_servicios_entrega' => 'entrega_en'],
        'notifications' => ['idx_notificaciones_tipo' => 'notifiable_type, notifiable_id, type'],
    ];

    private const REEMPLAZADOS = [
        'prestamos' => ['prestamos_estado_index' => 'estado'],
        'movimientos_inventario' => ['movimientos_inventario_tipo_index' => 'tipo'],
        'notifications' => ['notifications_notifiable_type_notifiable_id_index' => 'notifiable_type, notifiable_id'],
    ];

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $aplicados = [];
        try {
            foreach (self::INDICES as $tabla => $indices) {
                $this->cambiar($tabla, $indices, self::REEMPLAZADOS[$tabla] ?? []);
                $aplicados[] = $tabla;
            }
        } catch (Throwable $error) {
            $this->restaurar($aplicados);
            throw $error;
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $this->restaurar(array_keys(self::INDICES));
        }
    }

    /** @param list<string> $tablas */
    private function restaurar(array $tablas): void
    {
        foreach (array_reverse($tablas) as $tabla) {
            $this->cambiar($tabla, self::REEMPLAZADOS[$tabla] ?? [], self::INDICES[$tabla]);
        }
    }

    /**
     * @param  array<string, string>  $agregar
     * @param  array<string, string>  $retirar
     */
    private function cambiar(string $tabla, array $agregar, array $retirar): void
    {
        $operaciones = [];
        foreach ($agregar as $nombre => $columnas) {
            $operaciones[] = "ADD INDEX `$nombre` ($columnas)";
        }
        foreach (array_keys($retirar) as $nombre) {
            $operaciones[] = "DROP INDEX `$nombre`";
        }
        DB::statement("ALTER TABLE `$tabla` ".implode(', ', $operaciones));
    }
};
