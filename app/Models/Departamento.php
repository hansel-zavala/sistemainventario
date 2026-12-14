<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Departamento extends Model
{
    use HasFactory;

    protected $fillable = [
        'nombre',
        'sigla',
        'activo',
        'creado_por',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    /** @param  iterable<int, self>|null  $departamentos */
    public static function informaticaId(?iterable $departamentos = null): ?int
    {
        $departamentos ??= self::query()->where('activo', true)->get(['id', 'nombre', 'activo']);
        $coincidencias = collect($departamentos)->filter(fn (self $departamento): bool => $departamento->activo && in_array(Str::lower(Str::ascii(trim($departamento->nombre))), [
            'informatica', 'departamento de informatica',
        ], true)
        );

        return $coincidencias->count() === 1 ? $coincidencias->first()->id : null;
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'creado_por'
        );
    }
}
