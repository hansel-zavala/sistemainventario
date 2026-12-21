<?php

namespace App\Services\Taller;

use App\Services\Compartido\EncabezadoExportacion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class ConfiguracionTaller
{
    public const PERMISO = 'configuracion.taller.editar';

    public const TABLA = 'configuracion_taller';

    public const MAX_NOMBRE_JEFE = 150;

    public const MAX_CARGO_FIRMANTE = 150;

    public function __construct(private EncabezadoExportacion $encabezadoGeneral) {}

    /** @return array{lineas: list<string>, logo: string, mime: string} */
    public function encabezado(): array
    {
        return $this->leer()['encabezado'];
    }

    /** @return array{encabezado: array{lineas: list<string>, logo: string, mime: string}, nombreJefe: string, cargoFirmante: ?string, heredado: bool} */
    public function leer(): array
    {
        $configuracion = DB::table(self::TABLA)->find(1);

        if ($configuracion === null) {
            return [
                'encabezado' => $this->encabezadoGeneral->leer(),
                'nombreJefe' => '',
                'cargoFirmante' => null,
                'heredado' => true,
            ];
        }

        return [
            'encabezado' => [
                'lineas' => json_decode($configuracion->lineas, true, flags: JSON_THROW_ON_ERROR),
                'logo' => $configuracion->logo,
                'mime' => $configuracion->logo_mime,
            ],
            'nombreJefe' => $configuracion->nombre_jefe ?? '',
            'cargoFirmante' => $configuracion->cargo_firmante,
            'heredado' => false,
        ];
    }

    /** @param list<string> $lineas */
    public function guardar(array $lineas, ?UploadedFile $logo, string $nombreJefe, ?string $cargoFirmante = null): void
    {
        $ahora = now();
        $datos = [
            'id' => 1,
            'lineas' => json_encode($lineas, JSON_THROW_ON_ERROR),
            'nombre_jefe' => $nombreJefe !== '' ? $nombreJefe : null,
            'cargo_firmante' => $cargoFirmante !== '' ? $cargoFirmante : null,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ];
        $columnas = ['lineas', 'nombre_jefe', 'cargo_firmante', 'updated_at'];

        if ($logo !== null) {
            $datos['logo'] = base64_encode($logo->get());
            $datos['logo_mime'] = $logo->getMimeType();
            array_push($columnas, 'logo', 'logo_mime');
        } else {
            $encabezado = $this->encabezado();
            $datos['logo'] = $encabezado['logo'];
            $datos['logo_mime'] = $encabezado['mime'];
        }

        DB::table(self::TABLA)->upsert([$datos], ['id'], $columnas);
    }
}
