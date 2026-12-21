<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class IngresoTaller extends Model
{
    use HasFactory;

    public const CONDICIONES = ['Nuevo', 'Usado'];

    public const ESTADOS_FISICOS = ['Excelente', 'Bueno', 'Regular', 'Malo'];

    public const ESTADOS_INGRESO = [
        'borrador' => 'Borrador',
        'pendiente' => 'Pendiente de firma',
        'firmado' => 'Firmado',
    ];

    public const DATOS_EQUIPO = ['categoria_alta_id', 'tipo_equipo', 'marca', 'numero_inventario', 'numero_serie', 'modelo', 'color'];

    public const DATOS_FORMULARIO = [
        'fecha_ingreso', 'departamento_id', 'entregado_por',
        ...self::DATOS_EQUIPO,
        'alta_inventario',
        'condicion_equipo', 'estado_fisico', 'observaciones', 'motivo', 'autorizado_por', 'autoriza_respaldo',
    ];

    public const CAMPOS_HISTORIAL = [
        'folio' => 'Folio',
        'fecha_ingreso' => 'Fecha de ingreso',
        'departamento_id' => 'Identificador del departamento',
        'departamento_nombre' => 'Departamento',
        'entregado_por' => 'Entregado por',
        'tecnico_id' => 'Identificador del técnico',
        'tecnico_nombre' => 'Técnico receptor',
        'equipo_id' => 'Equipo de inventario',
        'equipo_taller_id' => 'Equipo de taller',
        'categoria_alta_id' => 'Identificador de la categoría',
        'categoria_nombre' => 'Categoría',
        'tipo_equipo' => 'Tipo de equipo',
        'marca' => 'Marca',
        'numero_inventario' => 'Número de inventario',
        'numero_serie' => 'Número de serie',
        'modelo' => 'Modelo',
        'color' => 'Color',
        'alta_inventario' => 'Alta en inventario',
        'condicion_equipo' => 'Condición del equipo',
        'estado_fisico' => 'Estado físico',
        'observaciones' => 'Observaciones',
        'motivo' => 'Motivo de ingreso',
        'autorizado_por' => 'Autorizado por',
        'autoriza_respaldo' => 'Autoriza respaldo',
    ];

    protected $table = 'ingresos_taller';

    protected $fillable = [
        ...self::DATOS_FORMULARIO,
        'borrador_token', 'tecnico_id', 'tecnico_nombre', 'departamento_nombre', 'categoria_nombre', 'equipo_id', 'equipo_taller_id',
    ];

    protected $attributes = ['version' => 0, 'revision' => 0, 'alta_inventario' => false];

    protected function casts(): array
    {
        return [
            'fecha_ingreso' => 'immutable_datetime',
            'firmado_en' => 'immutable_datetime',
            'autoriza_respaldo' => 'boolean',
            'alta_inventario' => 'boolean',
            'categoria_alta_id' => 'integer',
            'equipo_id' => 'integer',
            'equipo_taller_id' => 'integer',
            'departamento_id' => 'integer',
            'version' => 'integer',
            'revision' => 'integer',
        ];
    }

    public function equipoTaller(): BelongsTo
    {
        return $this->belongsTo(EquipoTaller::class);
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class, 'categoria_alta_id');
    }

    public function servicio(): HasOne
    {
        return $this->hasOne(ServicioTaller::class, 'ingreso_id');
    }

    public function emitido(): bool
    {
        return $this->folio !== null;
    }

    public static function formatearFolio(int $numero): string
    {
        return 'T-'.str_pad((string) $numero, 4, '0', STR_PAD_LEFT);
    }

    public function firmado(): bool
    {
        return $this->firmado_en !== null;
    }

    public function estado(): string
    {
        return self::ESTADOS_INGRESO[match (true) {
            $this->firmado() => 'firmado',
            $this->emitido() => 'pendiente',
            default => 'borrador',
        }];
    }

    #[Scope]
    protected function historialEquipo(Builder $query, int $equipoId): void
    {
        $query->whereNotNull('folio')
            ->where(fn (Builder $query) => $query->where('equipo_id', $equipoId)
                ->orWhereRelation('equipoTaller', 'equipo_id', $equipoId))
            ->orderByDesc('fecha_ingreso')->orderByDesc('id');
    }
}
