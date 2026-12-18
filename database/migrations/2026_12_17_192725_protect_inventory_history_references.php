<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const DETALLES = [
        'movimiento_inventario_detalles' => ['movimiento_inventario_id' => 'movimientos_inventario'],
        'prestamo_detalles' => ['prestamo_id' => 'prestamos'],
        'recarga_tinta_detalles' => ['recarga_tinta_id' => 'recargas_tinta'],
    ];

    private const HISTORIAL = [
        'ingresos_taller' => ['categoria_alta_id' => 'categorias', 'revisado_por' => 'users'],
        'servicios_taller' => ['ingreso_id' => 'ingresos_taller', 'registrado_por' => 'users'],
        'diagnosticos_taller' => ['registrado_por' => 'users'],
        'pases_salida' => ['equipo_id' => 'equipos', 'ingreso_id' => 'ingresos_taller', 'servicio_id' => 'servicios_taller'],
        'auditorias' => ['usuario_id' => 'users'],
        'report_histories' => ['user_id' => 'users'],
    ];

    private const ARTICULOS = ['insumo' => 'insumos', 'herramienta' => 'herramientas', 'tinta' => 'tintas'];

    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        $version = DB::scalar('SELECT VERSION()');
        if (DB::connection()->getDriverName() !== 'mysql' || str_contains($version, 'MariaDB') || version_compare($version, '8.0.23', '<')) {
            throw new RuntimeException('Las referencias de inventario requieren MySQL 8.0.23 o posterior.');
        }

        $this->validarDatos();
        $aplicadas = [];
        try {
            foreach (self::DETALLES + self::HISTORIAL as $tabla => $referencias) {
                $this->cambiarReferencias($tabla, $referencias, true);
                $aplicadas[$tabla] = $referencias;
            }
        } catch (Throwable $error) {
            // MySQL confirma cada ALTER por separado.
            $this->revertir($aplicadas);
            throw $error;
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $this->revertir(self::DETALLES + self::HISTORIAL);
        }
    }

    private function validarDatos(): void
    {
        if (DB::table('prestamo_detalles')->whereRaw('(equipo_id IS NULL) = (herramienta_id IS NULL)')->exists()) {
            throw new RuntimeException('Cada detalle de préstamo debe tener exactamente un equipo o una herramienta.');
        }

        foreach (self::ARTICULOS as $tipo => $tabla) {
            if (DB::table('movimiento_inventario_detalles as d')
                ->leftJoin($tabla.' as a', 'a.id', '=', 'd.item_id')
                ->where('d.tipo_item', $tipo)->whereNull('a.id')->exists()) {
                throw new RuntimeException("Existen movimientos sin referencia válida en $tabla.");
            }
        }
    }

    /** @param array<string, array<string, string>> $tablas */
    private function revertir(array $tablas): void
    {
        foreach (array_reverse($tablas) as $tabla => $referencias) {
            $this->cambiarReferencias($tabla, $referencias, false);
        }
    }

    /** @param array<string, string> $referencias */
    private function cambiarReferencias(string $tabla, array $referencias, bool $proteger): void
    {
        $cambios = [];
        foreach ($referencias as $columna => $destino) {
            if ($columna === 'revisado_por' && ! DB::connection()->getSchemaBuilder()->hasColumn($tabla, $columna)) {
                continue;
            }

            $original = $tabla.'_'.$columna.'_foreign';
            $historial = 'fk_hist_'.$tabla.'_'.$columna;
            [$anterior, $nueva] = $proteger ? [$original, $historial] : [$historial, $original];
            $accion = $proteger ? 'RESTRICT' : (isset(self::DETALLES[$tabla]) ? 'CASCADE' : 'SET NULL');
            $cambios[] = "DROP FOREIGN KEY `$anterior`";
            $cambios[] = "ADD CONSTRAINT `$nueva` FOREIGN KEY (`$columna`) REFERENCES `$destino` (id) ON DELETE $accion";
        }

        if ($tabla === 'prestamo_detalles') {
            $cambios[] = $proteger
                ? 'ADD CONSTRAINT chk_prestamo_activo_unico CHECK ((equipo_id IS NULL) <> (herramienta_id IS NULL))'
                : 'DROP CHECK chk_prestamo_activo_unico';
        }

        if ($tabla === 'movimiento_inventario_detalles') {
            foreach (self::ARTICULOS as $tipo => $destino) {
                $columna = $tipo.'_referencia_id';
                $clave = 'fk_movimiento_'.$tipo;
                if ($proteger) {
                    // Mantener tipo_item e item_id como única entrada, incluso en inserciones SQL directas.
                    $cambios[] = "ADD COLUMN `$columna` BIGINT UNSIGNED GENERATED ALWAYS AS (IF(tipo_item = '$tipo', item_id, NULL)) STORED INVISIBLE";
                    $cambios[] = "ADD CONSTRAINT `$clave` FOREIGN KEY (`$columna`) REFERENCES `$destino` (id) ON DELETE RESTRICT";
                } else {
                    $cambios[] = "DROP FOREIGN KEY `$clave`";
                    $cambios[] = "DROP COLUMN `$columna`";
                }
            }
        }

        DB::statement("ALTER TABLE `$tabla` ".implode(', ', $cambios));
    }
};
