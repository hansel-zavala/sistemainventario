<?php

namespace App\Services\Administracion\Auditorias;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ProteccionAuditorias
{
    public const MIGRACION = '2026_12_17_193943_protect_auditorias_with_triggers';

    public const PROCEDIMIENTO = 'verificar_proteccion_auditorias';

    public const EVENTOS = [
        'trg_auditorias_before_update' => 'UPDATE',
        'trg_auditorias_before_delete' => 'DELETE',
    ];

    public const BLOQUEO = "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El historial de auditoria es inmutable.'";

    // La cuenta de respaldo puede verificar estas definiciones sin permiso para modificar triggers.
    public const CREAR_PROCEDIMIENTO = "CREATE PROCEDURE verificar_proteccion_auditorias() SQL SECURITY DEFINER
        SELECT TRIGGER_NAME AS nombre, EVENT_MANIPULATION AS evento, ACTION_TIMING AS momento, ACTION_STATEMENT AS cuerpo
        FROM information_schema.triggers
        WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = 'auditorias'
        AND NOT EXISTS (SELECT 1 FROM information_schema.triggers WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE <> 'auditorias')
        AND NOT EXISTS (SELECT 1 FROM information_schema.routines WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME <> 'verificar_proteccion_auditorias')";

    public static function crearTrigger(string $nombre): string
    {
        return "CREATE TRIGGER `$nombre` BEFORE ".self::EVENTOS[$nombre].' ON auditorias FOR EACH ROW '.self::BLOQUEO;
    }

    public static function verificar(): void
    {
        $filas = DB::select('CALL '.self::PROCEDIMIENTO.'()');
        self::validarDefiniciones($filas);
    }

    /** @param list<object> $definiciones */
    public static function validarDefiniciones(array $definiciones): void
    {
        $filas = collect($definiciones)->keyBy('nombre');
        foreach (self::EVENTOS as $nombre => $evento) {
            $fila = $filas->get($nombre);
            if (! $fila || $fila->evento !== $evento || $fila->momento !== 'BEFORE' || $fila->cuerpo !== self::BLOQUEO) {
                throw new RuntimeException("Revise el trigger $nombre y compruebe que no se hayan agregado otros triggers o rutinas.");
            }
        }
        if ($filas->count() !== count(self::EVENTOS)) {
            throw new RuntimeException('Hay triggers adicionales en auditorias. Revise el respaldo antes de continuar.');
        }
    }

    public static function sqlRespaldo(): string
    {
        $sentencias = array_map(self::crearTrigger(...), array_keys(self::EVENTOS));
        $sentencias[] = self::CREAR_PROCEDIMIENTO;

        return "\n-- Protecciones de auditoría. Restaurar con una cuenta autorizada para crear triggers.\n".implode(";\n", $sentencias).";\n";
    }
}
