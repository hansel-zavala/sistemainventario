<?php

namespace App\Services\Compartido;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class EncabezadoExportacion
{
    public const PERMISO = 'configuracion.encabezado-exportacion.editar';

    public const TABLA = 'configuracion_encabezado_exportacion';

    public const LINEAS_INICIALES = [
        'Departamento de Informática',
        'Municipalidad de La Ceiba',
        'informatica@alcaldialaceiba.hn',
    ];

    public const MAX_LINEAS = 8;

    /** @return array{lineas: list<string>, logo: string, mime: string} */
    public function leer(): array
    {
        $configuracion = DB::table(self::TABLA)->find(1);

        return [
            'lineas' => json_decode($configuracion->lineas, true, flags: JSON_THROW_ON_ERROR),
            'logo' => $configuracion->logo ?? base64_encode(file_get_contents(public_path('image/escudo-exportacion.png'))),
            'mime' => $configuracion->logo_mime ?? 'image/png',
        ];
    }

    /** @param list<string> $lineas */
    public function guardar(array $lineas, ?UploadedFile $logo): void
    {
        $datos = ['lineas' => json_encode($lineas, JSON_THROW_ON_ERROR), 'updated_at' => now()];
        if ($logo !== null) {
            $datos['logo'] = base64_encode($logo->get());
            $datos['logo_mime'] = $logo->getMimeType();
        }

        DB::table(self::TABLA)->where('id', 1)->update($datos);
    }

    /** @param array{logo: string, mime: string} $encabezado */
    public static function imagen(array $encabezado): string
    {
        return 'data:'.$encabezado['mime'].';base64,'.$encabezado['logo'];
    }
}
