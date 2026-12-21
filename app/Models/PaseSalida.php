<?php

namespace App\Models;

use Database\Factories\PaseSalidaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaseSalida extends Model
{
    /** @use HasFactory<PaseSalidaFactory> */
    use HasFactory;

    public const CAMPOS_EQUIPO = [
        'tipo_equipo' => 'Tipo',
        'marca' => 'Marca',
        'modelo' => 'Modelo',
        'numero_serie' => 'Serie',
        'numero_inventario' => 'Inventario',
        'color' => 'Color',
    ];

    public const CAMPOS_HISTORIAL = [
        'servicio_id' => 'Identificador de la hoja de servicio',
        'ingreso_id' => 'Identificador del ingreso',
        'equipo_id' => 'Identificador del equipo de inventario',
        'registrado_por' => 'Identificador del usuario que emitió el pase',
        'fecha_salida' => 'Fecha de salida',
        'destino' => 'Destino',
        'responsable' => 'Responsable del equipo',
        'tecnico_asignado' => 'Técnico asignado',
        'justificacion' => 'Justificación',
        ...self::CAMPOS_EQUIPO,
    ];

    protected $table = 'pases_salida';

    protected $fillable = [
        'token', 'servicio_id', 'ingreso_id', 'equipo_id', 'registrado_por', 'fecha_salida', 'destino', 'responsable',
        'tecnico_asignado', 'justificacion', 'tipo_equipo', 'marca', 'modelo', 'numero_serie', 'numero_inventario', 'color',
    ];

    protected function casts(): array
    {
        return ['fecha_salida' => 'immutable_date', 'consecutivo' => 'integer'];
    }

    public function folio(): string
    {
        return self::formatearFolio($this->consecutivo ?? $this->id);
    }

    public static function formatearFolio(int $numero): string
    {
        return 'PS-'.str_pad((string) $numero, 6, '0', STR_PAD_LEFT);
    }
}
