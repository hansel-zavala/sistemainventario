<?php

namespace App\Models;

use Database\Factories\ServicioTallerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ServicioTaller extends Model
{
    /** @use HasFactory<ServicioTallerFactory> */
    use HasFactory;

    public const CAMPOS_EQUIPO = ['tipo_aparato', 'marca', 'modelo', 'numero_inventario', 'numero_serie', 'descripcion_equipo'];

    public const CAMPOS_HISTORIAL = [
        'ingreso_id' => 'Ingreso relacionado',
        'registrado_por' => 'Identificador del usuario que registró la hoja',
        'departamento' => 'Departamento',
        'usuario' => 'Usuario solicitante',
        'entrega_en' => 'Fecha y hora de entrega',
        'tipo_aparato' => 'Tipo de aparato',
        'marca' => 'Marca',
        'modelo' => 'Modelo',
        'numero_inventario' => 'Número de inventario',
        'numero_serie' => 'Número de serie',
        'descripcion_equipo' => 'Descripción del equipo',
        'falla_reportada' => 'Falla reportada',
        'accesorios' => 'Accesorios',
        'trabajo_realizado' => 'Trabajo realizado',
        'tecnico_asignado' => 'Técnico asignado',
        'recibido_por' => 'Recibido por',
        'recepcion_en' => 'Fecha y hora de recepción',
        'diagnostico_requerido' => '¿Se realizará un diagnóstico?',
    ];

    protected $table = 'servicios_taller';

    protected $fillable = [
        'token', 'ingreso_id', 'registrado_por', 'departamento', 'usuario', 'entrega_en',
        'tipo_aparato', 'marca', 'modelo', 'numero_inventario', 'numero_serie', 'descripcion_equipo',
        'falla_reportada', 'accesorios', 'trabajo_realizado', 'tecnico_asignado', 'recibido_por', 'recepcion_en',
    ];

    protected function casts(): array
    {
        return [
            'entrega_en' => 'immutable_datetime',
            'recepcion_en' => 'immutable_datetime',
            'diagnostico_requerido' => 'boolean',
            'consecutivo' => 'integer',
        ];
    }

    public function ingreso(): BelongsTo
    {
        return $this->belongsTo(IngresoTaller::class);
    }

    /** @return HasOne<DiagnosticoTaller, $this> */
    public function diagnostico(): HasOne
    {
        return $this->hasOne(DiagnosticoTaller::class, 'servicio_id');
    }

    /** @return HasOne<PaseSalida, $this> */
    public function paseSalida(): HasOne
    {
        return $this->hasOne(PaseSalida::class, 'servicio_id');
    }

    public function puedeAvanzarAPase(): bool
    {
        return $this->diagnostico_requerido === false || $this->diagnostico !== null || $this->paseSalida !== null;
    }

    public function folio(): string
    {
        return self::formatearFolio($this->consecutivo ?? $this->id);
    }

    public static function formatearFolio(int $id): string
    {
        return str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }
}
