<?php

namespace App\Services\Administracion\Respaldos;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class RestaurarDatosInventario
{
    // Los padres preceden a sus dependientes. El borrado se hace en orden inverso.
    private const TABLAS = [
        'categorias', 'departamentos', 'marcas', 'tipos_equipo', 'unidades_medida',
        'categoria_marca', 'categoria_tipo_equipo', 'equipos', 'equipos_taller',
        'herramientas', 'insumos', 'tintas', 'ingresos_taller', 'servicios_taller',
        'diagnosticos_taller', 'hojas_servicio', 'pases_salida', 'movimientos_inventario',
        'movimiento_inventario_detalles', 'prestamos', 'prestamo_detalles', 'prestamo_devoluciones',
        'recargas_tinta', 'recarga_tinta_detalles', 'report_histories', 'notifications',
    ];

    /** @return array<string,int> */
    public function revisar(Connection $copia, Connection $destino): array
    {
        $usuarios = $destino->table('users')->pluck('email', 'id');
        foreach ($copia->table('users')->select('id', 'email')->cursor() as $usuario) {
            if ($usuarios->get($usuario->id) !== $usuario->email) {
                throw new RuntimeException('Las identidades de los usuarios no coinciden.');
            }
        }
        $filas = [];
        foreach (self::TABLAS as $tabla) {
            $estructura = static function (Connection $conexion) use ($tabla): string {
                $sql = $conexion->selectOne("SHOW CREATE TABLE `$tabla`")->{'Create Table'};
                if (! str_contains($sql, 'ENGINE=InnoDB')) {
                    throw new RuntimeException('Se requieren tablas transaccionales.');
                }

                return preg_replace(
                    ['/ AUTO_INCREMENT=\d+/', '/^(  `[^`]+` \w+(?:\([\d,]+\))?) CHARACTER SET (\w+) COLLATE \2_/m'],
                    ['', '$1 COLLATE $2_'], $sql
                );
            };
            if ($estructura($copia) !== $estructura($destino)) {
                throw new RuntimeException("Esquema incompatible en $tabla.");
            }
            $filas[$tabla] = $copia->table($tabla)->count();
        }

        return $filas;
    }

    private function huella(Connection $conexion, string $tabla, bool $bloquear = false): string
    {
        $consulta = $conexion->table($tabla);
        $indices = $conexion->select("SHOW INDEX FROM `$tabla` WHERE Key_name = 'PRIMARY'");
        if (! $indices) {
            throw new RuntimeException('Se requiere una clave primaria estable.');
        }
        foreach ($indices as $indice) {
            $consulta->orderBy($indice->Column_name);
        }
        if ($bloquear) {
            $consulta->lockForUpdate();
        }
        $hash = hash_init('sha256');
        foreach ($consulta->cursor() as $fila) {
            hash_update($hash, serialize($fila));
        }

        return hash_final($hash);
    }

    /** @return array<string,string> */
    public function estado(Connection $conexion): array
    {
        $huellas = [];
        foreach (self::TABLAS as $tabla) {
            $huellas[$tabla] = $this->huella($conexion, $tabla);
        }

        return $huellas;
    }

    /** @param array<string,string> $antes */
    public function aplicar(Connection $copia, Connection $destino, array $antes, callable $confirmar): void
    {
        if ($copia->getDatabaseName() === $destino->getDatabaseName() || ! $destino->scalar('SELECT @@FOREIGN_KEY_CHECKS')) {
            throw new RuntimeException('Conexión de recuperación no segura.');
        }
        $this->revisar($copia, $destino);
        $destino->transaction(function () use ($copia, $destino, $antes, $confirmar): void {
            foreach (self::TABLAS as $tabla) {
                if ($this->huella($destino, $tabla, true) !== $antes[$tabla]) {
                    throw new OrigenModificado('Los datos cambiaron durante el respaldo preventivo.');
                }
            }
            foreach (array_reverse(self::TABLAS) as $tabla) {
                $destino->table($tabla)->delete();
            }
            foreach (self::TABLAS as $tabla) {
                $columnas = $copia->table('information_schema.columns')->where('table_schema', $copia->getDatabaseName())
                    ->where('table_name', $tabla)->where('generation_expression', '')->pluck('COLUMN_NAME')->all();
                foreach ($copia->table($tabla)->select($columnas)->cursor()->chunk(100) as $lote) {
                    $destino->table($tabla)->insert($lote->map(static fn (object $fila): array => (array) $fila)->values()->all());
                }
                if ($this->huella($destino, $tabla) !== $this->huella($copia, $tabla)) {
                    throw new RuntimeException("Diferencia al comprobar $tabla.");
                }
            }
            DB::usingConnection($destino->getName(), function () use ($confirmar): void {
                $diagnostico = app(DiagnosticoInventario::class);
                if (array_sum(array_column($diagnostico->revisarDatos(), 'total')) || array_sum($diagnostico->revisarClaves())) {
                    throw new RuntimeException('La comprobación final de integridad falló.');
                }
                $confirmar();
            });
        });
    }
}
