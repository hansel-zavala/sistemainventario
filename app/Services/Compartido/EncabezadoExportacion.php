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

    public const REGLAS_LOGO = ['nullable', 'image', 'mimetypes:image/png,image/jpeg', 'max:512', 'dimensions:max_width=1200,max_height=1200'];

    public function __construct(private readonly DisenoExportaciones $diseno) {}

    /** @return array{lineas: list<string>, logo: string, mime: string, personalizado: bool} */
    public function leer(): array
    {
        $configuracion = DB::table(self::TABLA)->find(1);

        return [
            'personalizado' => $configuracion->logo !== null,
            'lineas' => json_decode($configuracion->lineas, true, flags: JSON_THROW_ON_ERROR),
            'logo' => $configuracion->logo ?? base64_encode(file_get_contents(public_path('image/escudo-exportacion.png'))),
            'mime' => $configuracion->logo_mime ?? 'image/png',
        ];
    }

    /** @param list<string> $lineas */
    public function guardar(array $lineas, ?UploadedFile $logo): void
    {
        $this->diseno->guardarEncabezado($lineas, $logo);
    }

    /** @param array{logo: string, mime: string} $encabezado */
    public static function imagen(array $encabezado): string
    {
        return 'data:'.$encabezado['mime'].';base64,'.$encabezado['logo'];
    }
}
