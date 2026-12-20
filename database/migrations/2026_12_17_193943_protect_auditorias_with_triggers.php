<?php

use App\Services\Administracion\Auditorias\ProteccionAuditorias;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        if (DB::connection()->getDriverName() !== 'mysql') {
            throw new RuntimeException('La protección de auditorías requiere MySQL.');
        }

        $creados = [];
        $procedimientoCreado = false;
        try {
            foreach (array_keys(ProteccionAuditorias::EVENTOS) as $nombre) {
                DB::unprepared(ProteccionAuditorias::crearTrigger($nombre));
                $creados[] = $nombre;
            }
            DB::unprepared(ProteccionAuditorias::CREAR_PROCEDIMIENTO);
            $procedimientoCreado = true;
            ProteccionAuditorias::verificar();
        } catch (Throwable $error) {
            if ($procedimientoCreado) {
                DB::statement('DROP PROCEDURE '.ProteccionAuditorias::PROCEDIMIENTO);
            }
            $this->retirar($creados);
            if (in_array($error->errorInfo[1] ?? null, [1142, 1227, 1419], true)) {
                throw new RuntimeException('Se necesitan permisos administrativos. Ejecute php artisan inventario:proteger-auditorias en la terminal local.', 0, $error);
            }
            throw $error;
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('DROP PROCEDURE IF EXISTS '.ProteccionAuditorias::PROCEDIMIENTO);
            $this->retirar(array_keys(ProteccionAuditorias::EVENTOS));
        }
    }

    /** @param list<string> $nombres */
    private function retirar(array $nombres): void
    {
        foreach (array_reverse($nombres) as $nombre) {
            DB::statement("DROP TRIGGER IF EXISTS `$nombre`");
        }
    }
};
