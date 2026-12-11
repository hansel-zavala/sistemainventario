<?php

namespace App\Models;

use Database\Factories\DiagnosticoTallerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DiagnosticoTaller extends Model
{
    /** @use HasFactory<DiagnosticoTallerFactory> */
    use HasFactory;

    public const CAMPOS_EQUIPO = ['tipo_aparato', 'marca', 'modelo', 'numero_serie', 'numero_inventario', 'color'];

    public const CAMPOS_HISTORIAL = [
        'servicio_id' => 'Identificador de la hoja de servicio',
        'registrado_por' => 'Identificador del usuario que registró el diagnóstico',
        'fecha' => 'Fecha del diagnóstico',
        'departamento' => 'Departamento',
        'tipo_aparato' => 'Tipo de aparato',
        'marca' => 'Marca',
        'modelo' => 'Modelo',
        'numero_inventario' => 'Número de inventario',
        'numero_serie' => 'Número de serie',
        'color' => 'Color',
        'descripcion_equipo' => 'Descripción del equipo',
        'descripcion_fallo' => 'Descripción del fallo',
        'tecnico_asignado' => 'Técnico asignado',
    ];

    protected $table = 'diagnosticos_taller';

    protected $fillable = [
        'servicio_id', 'registrado_por', 'fecha', 'departamento', 'tipo_aparato', 'marca',
        'modelo', 'numero_inventario', 'numero_serie', 'color', 'descripcion_equipo',
        'descripcion_fallo', 'tecnico_asignado',
    ];

    protected function casts(): array
    {
        return ['fecha' => 'immutable_date'];
    }

    /** @return array<string, string|null> */
    public function datosEquipo(): array
    {
        return [
            'Tipo' => $this->tipo_aparato,
            'Marca' => $this->marca,
            'Modelo' => $this->modelo,
            'Serie' => $this->numero_serie,
            'Inventario' => $this->numero_inventario,
            'Color' => $this->color,
        ];
    }
}
