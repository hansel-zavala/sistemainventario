<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use App\Models\User;
use Illuminate\Support\Str;

final class CatalogoReportes
{
    public const CATEGORIAS = [
        'inventario' => ['Inventario', 'inventory', 'Reportes de inventario'],
        'movimientos' => ['Movimientos', 'movements', 'Reportes de movimientos'],
        'taller' => ['Taller', 'tools', 'Reportes de taller'],
        'departamentos' => ['Departamentos', 'building', 'Reportes por departamento'],
        'administrativos' => ['Administrativos', 'shield', 'Reportes administrativos'],
    ];

    /** @param list<Reporte>|null $reportes */
    public function __construct(private readonly ?array $reportes = null) {}

    /** @return array<string, Reporte> */
    public function disponibles(User $usuario): array
    {
        abort_unless($usuario->can('reportes.ver'), 403);

        $disponibles = [];
        $catalogo = $this->reportes ?? [
            ...ReporteInventario::catalogo($usuario), ...ReporteMovimiento::catalogo($usuario),
            ...ReporteTaller::catalogo($usuario), ...ReporteDepartamento::catalogo($usuario),
            ...ReporteAdministrativo::catalogo($usuario),
        ];
        foreach ($catalogo as $reporte) {
            if ($reporte->permisosOrigen !== [] && $usuario->can(['reportes.'.$reporte->categoria, ...$reporte->permisosOrigen])) {
                $disponibles[$reporte->clave] = $reporte;
            }
        }

        return $disponibles;
    }

    public function obtener(User $usuario, string $tipo): Reporte
    {
        return $this->disponibles($usuario)[$tipo] ?? abort(404);
    }

    /**
     * @param  array<string, Reporte>  $disponibles
     * @return array<string, Reporte>
     */
    public function buscar(array $disponibles, string $categoria, string $buscar): array
    {
        $texto = Str::lower(Str::ascii(trim($buscar)));

        return array_filter($disponibles, static function (Reporte $reporte) use ($categoria, $texto): bool {
            if ($categoria !== '' && $categoria !== $reporte->categoria) {
                return false;
            }

            $contenido = implode(' ', [$reporte->nombre, $reporte->descripcion, self::CATEGORIAS[$reporte->categoria][0], ...$reporte->palabrasClave]);

            return str_contains(Str::lower(Str::ascii($contenido)), $texto);
        });
    }
}
