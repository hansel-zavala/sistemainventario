<?php

namespace App\Services\Administracion\Respaldos;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

class DiagnosticoInventario
{
    private const REGLAS = [
        'insumos' => 'SELECT id FROM insumos WHERE cantidad_actual < 0 OR stock_minimo < 0',
        'herramientas' => 'SELECT id FROM herramientas WHERE cantidad_actual < 0 OR stock_minimo < 0',
        'tintas' => 'SELECT id FROM tintas WHERE porcentaje_botella_abierta NOT BETWEEN 0 AND 100 OR stock_minimo_botellas < 0 OR botellas_completas < 0',
        'recargas' => 'SELECT id FROM recarga_tinta_detalles WHERE porcentaje_antes NOT BETWEEN 0 AND 100 OR porcentaje_despues NOT BETWEEN 0 AND 100 OR porcentaje_agregado <= 0 OR porcentaje_despues <> porcentaje_antes + porcentaje_agregado',
        'activos_prestados' => 'SELECT id FROM prestamo_detalles WHERE (equipo_id IS NULL) = (herramienta_id IS NULL)',
        'cantidades_prestadas' => 'SELECT id FROM prestamo_detalles WHERE cantidad_prestada <= 0 OR cantidad_devuelta NOT BETWEEN 0 AND cantidad_prestada',
        'estado_detalle' => "SELECT id FROM prestamo_detalles
            WHERE estado NOT IN ('prestado','devuelto','cancelado')
            OR (estado = 'devuelto') <> (cantidad_prestada = cantidad_devuelta)
            OR (estado = 'cancelado' AND cantidad_devuelta <> 0)",
        'equipos_duplicados' => "SELECT equipo_id AS id FROM prestamo_detalles WHERE equipo_id IS NOT NULL AND estado = 'prestado' GROUP BY equipo_id HAVING COUNT(*) > 1",
        'herramientas_sobreprestadas' => "SELECT h.id FROM herramientas h
            JOIN prestamo_detalles d ON d.herramienta_id = h.id
            WHERE d.estado = 'prestado'
            GROUP BY h.id, h.cantidad_actual
            HAVING SUM(d.cantidad_prestada - d.cantidad_devuelta) > h.cantidad_actual",
        'prestamos' => "SELECT p.id FROM prestamos p
            WHERE fecha_prevista_devolucion < fecha_prestamo
            OR NOT EXISTS (SELECT 1 FROM prestamo_detalles d WHERE d.prestamo_id = p.id)
            OR p.estado NOT IN ('pendiente_firma','activo','completado','cancelado')
            OR (p.estado IN ('activo','pendiente_firma')) <> EXISTS (
                SELECT 1 FROM prestamo_detalles d WHERE d.prestamo_id = p.id AND d.estado = 'prestado'
            )",
        'fechas_servicio' => 'SELECT id FROM servicios_taller WHERE recepcion_en < entrega_en',
        'devoluciones' => 'SELECT r.id FROM prestamo_devoluciones r JOIN prestamo_detalles d ON d.id=r.prestamo_detalle_id JOIN prestamos p ON p.id=d.prestamo_id WHERE r.cantidad <= 0 OR r.fecha_devolucion < p.fecha_prestamo',
        'movimientos' => "SELECT d.id FROM movimiento_inventario_detalles d
            JOIN movimientos_inventario m ON m.id = d.movimiento_inventario_id
            WHERE d.cantidad < 0 OR (m.tipo <> 'apertura' AND d.cantidad = 0)
            OR (m.tipo = 'apertura' AND d.existencia_anterior <> 0)
            OR d.existencia_anterior < 0 OR d.existencia_posterior < 0
            OR m.tipo NOT IN ('apertura','entrada','salida')
            OR d.existencia_posterior <> d.existencia_anterior +
                CASE WHEN m.tipo = 'salida' THEN -d.cantidad ELSE d.cantidad END",
        'movimientos_sin_detalles' => 'SELECT m.id FROM movimientos_inventario m WHERE NOT EXISTS (
            SELECT 1 FROM movimiento_inventario_detalles d WHERE d.movimiento_inventario_id = m.id
        )',
        'referencias' => "SELECT d.id FROM movimiento_inventario_detalles d WHERE NOT (
            (tipo_item='herramienta' AND EXISTS (SELECT 1 FROM herramientas WHERE id=d.item_id)) OR
            (tipo_item='insumo' AND EXISTS (SELECT 1 FROM insumos WHERE id=d.item_id)) OR
            (tipo_item='tinta' AND EXISTS (SELECT 1 FROM tintas WHERE id=d.item_id)))",
    ];

    /** @return array<string, array{total:int, ejemplos:array<int, mixed>}> */
    public function revisarDatos(): array
    {
        $resultados = [];
        foreach (self::REGLAS as $nombre => $consulta) {
            $resultados[$nombre] = $this->resumen($consulta);
        }

        return $resultados;
    }

    /** @return array{total:int, ejemplos:array<int, mixed>} */
    private function resumen(string $consulta): array
    {
        $total = (int) DB::scalar("SELECT COUNT(*) FROM ($consulta) hallazgos");

        return ['total' => $total, 'ejemplos' => $total ? DB::select("SELECT id FROM ($consulta) hallazgos ORDER BY id LIMIT 10") : []];
    }

    public function generar(): string
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            throw new RuntimeException('El diagnóstico de esquema requiere MySQL.');
        }

        return DB::usingConnection('lectura', fn (): string => $this->guardarInforme());
    }

    private function guardarInforme(): string
    {
        $informe = [
            'fecha' => now()->toIso8601String(),
            'motor' => DB::scalar('SELECT VERSION()'),
            'tablas' => DB::select("SELECT table_name, engine, table_rows AS filas_estimadas, data_length, index_length, table_collation FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY table_name"),
            'columnas' => DB::select('SELECT table_name, column_name, column_type, is_nullable, column_default, extra FROM information_schema.columns WHERE table_schema=DATABASE() ORDER BY table_name, ordinal_position'),
            'indices' => DB::select('SELECT table_name, index_name, non_unique, seq_in_index, column_name, sub_part FROM information_schema.statistics WHERE table_schema=DATABASE() ORDER BY table_name,index_name,seq_in_index'),
            'restricciones' => DB::select('SELECT table_name, constraint_name, constraint_type FROM information_schema.table_constraints WHERE table_schema=DATABASE()'),
            'relaciones' => DB::select('SELECT table_name, constraint_name, referenced_table_name, update_rule, delete_rule FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE()'),
            'criticos' => $this->revisarDatos(),
            'huerfanos' => $this->revisarClaves(),
            'advertencias' => [
                'devoluciones_sin_conciliar' => $this->resumen('SELECT d.id FROM prestamo_detalles d WHERE cantidad_devuelta <> (SELECT COALESCE(SUM(cantidad),0) FROM prestamo_devoluciones WHERE prestamo_detalle_id=d.id)'),
                'insumos_repetidos' => $this->resumen('SELECT MIN(id) AS id FROM insumos GROUP BY LOWER(TRIM(nombre)), categoria_id, marca_id, unidad_medida_id HAVING COUNT(*) > 1'),
            ],
            'rendimiento' => $this->medirConsultas(),
        ];

        $directorio = storage_path('app/private/inventario');
        File::ensureDirectoryExists($directorio, 0700);
        $ruta = $directorio.'/diagnostico-'.now()->format('Ymd-His-u').'.json';
        if (File::put($ruta, json_encode($informe, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('No se pudo guardar el diagnóstico.');
        }

        return $ruta;
    }

    /** @return array<string, int> */
    public function revisarClaves(): array
    {
        $columnas = DB::select('SELECT table_name AS origen, constraint_name AS clave, column_name AS columna, referenced_table_schema AS esquema, referenced_table_name AS destino, referenced_column_name AS referencia FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND referenced_table_name IS NOT NULL ORDER BY ordinal_position');
        $resultados = [];
        $citar = static fn (string $nombre): string => '`'.str_replace('`', '``', $nombre).'`';

        foreach (collect($columnas)->groupBy(fn (object $fila): string => $fila->origen.'.'.$fila->clave) as $clave => $grupo) {
            $fila = $grupo->first();
            $origen = $citar($fila->origen);
            $destino = $citar($fila->esquema).'.'.$citar($fila->destino);
            $presentes = $grupo->map(fn (object $campo): string => 'o.'.$citar($campo->columna).' IS NOT NULL')->implode(' AND ');
            $relacion = $grupo->map(fn (object $campo): string => 'o.'.$citar($campo->columna).' = d.'.$citar($campo->referencia))->implode(' AND ');
            $resultados[$clave] = (int) DB::scalar("SELECT COUNT(*) FROM $origen o WHERE $presentes AND NOT EXISTS (SELECT 1 FROM $destino d WHERE $relacion)");
        }

        return $resultados;
    }

    /** @return array<string, mixed> */
    private function medirConsultas(): array
    {
        $resultados = [];
        foreach ([
            'stock' => 'SELECT id FROM insumos WHERE activo=1 AND cantidad_actual <= stock_minimo',
            'vencidos' => "SELECT id FROM prestamos WHERE estado='activo' AND fecha_prevista_devolucion < NOW()",
            'historial' => 'SELECT id FROM movimientos_inventario ORDER BY fecha_movimiento DESC LIMIT 25',
            'auditorias' => 'SELECT id FROM auditorias ORDER BY created_at DESC LIMIT 25',
            'actividad' => 'SELECT tipo, DATE(fecha_movimiento), COUNT(*) FROM movimientos_inventario WHERE fecha_movimiento >= CURRENT_DATE - INTERVAL 30 DAY GROUP BY tipo, DATE(fecha_movimiento)',
            'entradas' => "SELECT id FROM movimientos_inventario WHERE tipo='entrada' ORDER BY fecha_movimiento DESC, id DESC LIMIT 25",
            'pendientes' => "SELECT id FROM prestamos WHERE estado='activo' ORDER BY fecha_prestamo DESC, id DESC LIMIT 25",
            'recargas' => 'SELECT id FROM recargas_tinta ORDER BY created_at DESC, id DESC LIMIT 25',
            'ingresos' => 'SELECT id FROM ingresos_taller WHERE folio IS NOT NULL ORDER BY fecha_ingreso DESC, id DESC LIMIT 25',
            'servicios' => 'SELECT id FROM servicios_taller ORDER BY entrega_en DESC, id DESC LIMIT 25',
            'reportes' => 'SELECT id FROM report_histories WHERE created_at >= CURRENT_DATE - INTERVAL 30 DAY ORDER BY id DESC LIMIT 25',
            'alertas' => "SELECT id FROM notifications WHERE notifiable_type='App\\\\Models\\\\User' AND notifiable_id=(SELECT MIN(id) FROM users) AND type IN ('alerta:prestamos','alerta:insumos','alerta:taller') ORDER BY created_at DESC",
        ] as $nombre => $sql) {
            $inicio = hrtime(true);
            $filas = DB::select($sql);
            $resultados[$nombre] = ['ms' => (hrtime(true) - $inicio) / 1e6, 'filas' => count($filas), 'sql' => $sql, 'plan' => DB::select("EXPLAIN $sql")];
        }

        return $resultados;
    }
}
