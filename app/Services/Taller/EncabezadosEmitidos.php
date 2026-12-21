<?php

namespace App\Services\Taller;

use Illuminate\Support\Facades\DB;

final class EncabezadosEmitidos
{
    public const TABLA = 'taller_encabezados_emitidos';

    public function __construct(private ConfiguracionTaller $configuracion) {}

    public function fijar(): string
    {
        ['encabezado' => $encabezado, 'nombreJefe' => $nombreJefe] = $this->configuracion->leer();
        $datos = [
            'lineas' => json_encode($encabezado['lineas'], JSON_THROW_ON_ERROR),
            'logo' => $encabezado['logo'],
            'logo_mime' => $encabezado['mime'],
            'nombre_jefe' => $nombreJefe,
        ];
        $id = hash('sha256', json_encode($datos, JSON_THROW_ON_ERROR));
        $tabla = DB::table(self::TABLA);
        if (! $tabla->where('id', $id)->exists()) {
            $tabla->insertOrIgnore(['id' => $id, ...$datos]);
        }

        return $id;
    }

    /** @return array{encabezado: array{lineas: list<string>, logo: string, mime: string}, nombreJefe: string} */
    public function paraImpresion(?string $id): array
    {
        if ($id === null) {
            return ['encabezado' => $this->configuracion->encabezado(), 'nombreJefe' => ''];
        }

        $version = DB::table(self::TABLA)->where('id', $id)->firstOrFail();

        return [
            'encabezado' => [
                'lineas' => json_decode($version->lineas, true, flags: JSON_THROW_ON_ERROR),
                'logo' => $version->logo,
                'mime' => $version->logo_mime,
            ],
            'nombreJefe' => $version->nombre_jefe,
        ];
    }
}
