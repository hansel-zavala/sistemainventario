<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use App\Models\Categoria;
use App\Models\Departamento;
use App\Models\Equipo;
use App\Models\Herramienta;
use App\Models\Insumo;
use App\Models\Marca;
use App\Models\Prestamo;
use App\Models\Tinta;
use App\Models\TipoEquipo;
use App\Models\UnidadMedida;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final readonly class ReporteInventario extends Reporte implements ReporteExportable
{
    private const ARTICULOS = [
        'equipos' => 'Equipos',
        'herramientas' => 'Herramientas',
        'insumos' => 'Insumos',
        'tintas' => 'Tinta',
    ];

    /** @return array<string, string> */
    public static function titulos(): array
    {
        return self::titulosPorClave(self::definiciones(), 'inventario.');
    }

    /** @return array<string, array{0: string, ...}> */
    private static function definiciones(): array
    {
        return [
            'equipos' => ['Equipos tecnológicos', 'Consulta la identificación, procedencia y disponibilidad de cada equipo.', 'monitor', ['equipos'], [
                'codigo' => 'N.º de inventario', 'categoria' => 'Categoría', 'tipo' => 'Tipo de equipo', 'marca' => 'Marca',
                'modelo' => 'Modelo', 'serie' => 'Serie', 'departamento' => 'Procedencia', 'disponibilidad' => 'Disponibilidad', 'estado' => 'Estado',
            ], ['computadoras', 'serie', 'marca']],
            'herramientas' => ['Inventario de herramientas', 'Distingue el control individual y por cantidad, las reservas y los préstamos.', 'tools', ['herramientas'], [
                'codigo' => 'Código', 'nombre' => 'Herramienta', 'categoria' => 'Categoría', 'control' => 'Control', 'unidad' => 'Unidad',
                'actual' => 'Registrada', 'disponible' => 'Disponible', 'prestada' => 'Prestada', 'reservada' => 'Reservada', 'estado' => 'Estado',
            ], ['disponibilidad', 'existencias']],
            'insumos' => ['Inventario de insumos', 'Compara existencias y mínimos por categoría y unidad de medida.', 'box', ['insumos'], [
                'nombre' => 'Insumo', 'categoria' => 'Categoría', 'unidad' => 'Unidad', 'actual' => 'Existencia', 'minimo' => 'Mínimo', 'estado' => 'Estado',
            ], ['stock', 'materiales']],
            'tintas' => ['Inventario de tinta', 'Consulta botellas completas, porcentaje abierto y existencia equivalente.', 'drop', ['tintas'], [
                'nombre' => 'Referencia', 'marca' => 'Marca', 'color' => 'Color', 'completas' => 'Botellas completas', 'abierta' => 'Botella abierta (%)',
                'actual' => 'Equivalente en botellas', 'estado' => 'Estado',
            ], ['impresoras', 'tintas']],
            'existencias-bajas' => ['Existencias bajas', 'Identifica artículos activos con existencias iguales o inferiores al mínimo.', 'box-out', ['herramientas', 'insumos', 'tintas'], [
                'tipo' => 'Tipo', 'nombre' => 'Artículo', 'actual' => 'Existencia', 'minimo' => 'Mínimo', 'unidad' => 'Unidad', 'faltante' => 'Faltante para el mínimo',
            ], ['stock', 'reposición', 'insumos', 'tinta', 'herramientas']],
            'prestados' => ['Equipos y herramientas prestadas', 'Consulta entregas pendientes de devolución, su destino y la persona responsable.', 'loan', ['equipos', 'herramientas'], [
                'prestamo' => 'Préstamo', 'fecha' => 'Fecha de préstamo', 'tipo' => 'Tipo', 'codigo' => 'Código', 'articulo' => 'Artículo',
                'departamento' => 'Departamento', 'responsable' => 'Responsable', 'pendiente' => 'Pendiente', 'unidad' => 'Unidad',
            ], ['préstamos', 'parciales']],
            'inactivos' => ['Registros inactivos', 'Revisa los artículos desactivados por tipo de inventario.', 'inventory', array_keys(self::ARTICULOS), [
                'tipo' => 'Tipo', 'id' => 'ID', 'codigo' => 'Código o referencia', 'nombre' => 'Artículo', 'estado' => 'Estado',
            ], ['bajas', 'equipos', 'herramientas', 'insumos', 'tinta']],
        ];

    }

    /** @return list<self> */
    public static function catalogo(User $usuario): array
    {
        $definiciones = self::definiciones();
        $reportes = [];
        foreach ($definiciones as $clave => [$nombre, $descripcion, $icono, $tipos, $columnas, $palabras]) {
            $origenes = array_map(static fn (string $tipo): string => 'inventario.'.$tipo,
                array_filter($tipos, static fn (string $tipo): bool => $usuario->can("inventario.$tipo.ver")));
            if ($origenes === []) {
                continue;
            }
            if ($clave === 'prestados') {
                $origenes[] = 'movimientos.prestamos';
            }
            $permisos = static fn (string $accion): array => array_values(array_map(static fn (string $origen): string => $origen.'.'.$accion, $origenes));
            $formatos = $usuario->can($permisos('exportar'))
                ? array_values(array_filter(['pdf', 'excel'], static fn (string $formato): bool => $usuario->can('reportes.'.$formato)))
                : [];
            $reportes[] = new self('inventario.'.$clave, $nombre, $descripcion, 'inventario', $icono, $permisos('ver'), $columnas, $palabras, $formatos,
                dependencias: $clave === 'equipos' ? [
                    'categoria' => ['tipo', 'marca', 'departamento'],
                    'tipo' => ['marca', 'departamento'],
                    'marca' => ['departamento'],
                ] : []);
        }

        return $reportes;
    }

    /** @return array<string, string> */
    public function articulos(): array
    {
        return array_filter(self::ARTICULOS, fn (string $tipo): bool => in_array("inventario.$tipo.ver", $this->permisosOrigen, true), ARRAY_FILTER_USE_KEY);
    }

    public function filtros(array $seleccion): array
    {
        $campo = static fn (string $etiqueta, array $opciones): array => compact('etiqueta', 'opciones');
        $estado = $campo('Estado del registro', ['activo' => 'Activo', 'inactivo' => 'Inactivo']);
        $tipos = $campo('Tipo de artículo', $this->articulos());

        return match ($this->clave) {
            'inventario.equipos' => [
                ...$this->catalogosEquipo($seleccion),
                'disponibilidad' => $campo('Disponibilidad', ['disponible' => 'Disponible', 'prestado' => 'Prestado', 'reservado' => 'Reservado']),
                'estado' => $estado,
            ],
            'inventario.herramientas' => [
                'control' => $campo('Control', ['individual' => 'Individual', 'cantidad' => 'Por cantidad']),
                'categoria' => $campo('Categoría', Categoria::whereIn('id', Herramienta::select('categoria_id'))->orderBy('nombre')->pluck('nombre', 'id')->all()),
                'disponibilidad' => $campo('Disponibilidad', ['disponible' => 'Con disponibilidad', 'agotada' => 'Sin disponibilidad']),
                'estado' => $estado,
            ],
            'inventario.insumos' => [
                'categoria' => $campo('Categoría', Categoria::whereIn('id', Insumo::select('categoria_id'))->orderBy('nombre')->pluck('nombre', 'id')->all()),
                'unidad' => $campo('Unidad de medida', UnidadMedida::whereIn('id', Insumo::select('unidad_medida_id'))->orderBy('nombre_singular')->pluck('nombre_singular', 'id')->all()),
                'nivel' => $campo('Nivel de existencias', ['bajo' => 'En el mínimo o por debajo', 'normal' => 'Sobre el mínimo']),
                'estado' => $estado,
            ],
            'inventario.tintas' => [
                'marca' => $campo('Marca', Marca::whereIn('id', Tinta::select('marca_id'))->orderBy('nombre')->pluck('nombre', 'id')->all()),
                'referencia' => $campo('Referencia', Tinta::query()->distinct()->orderBy('nombre')->pluck('nombre', 'nombre')->all()),
                'color' => $campo('Color', Tinta::query()->distinct()->orderBy('color')->pluck('color', 'color')->all()),
                'estado' => $estado,
            ],
            'inventario.prestados' => [
                'articulo' => $tipos,
                'departamento' => $campo('Departamento de destino', Departamento::whereIn('id', Prestamo::select('departamento_destino_id')->where('estado', 'activo')
                    ->whereHas('detalles', function (Builder $consulta): void {
                        ConsultaInventario::limitarPrestados($consulta, $this->articulos());
                    }))
                    ->orderBy('nombre')->pluck('nombre', 'id')->all()),
            ],
            default => ['articulo' => $tipos],
        };
    }

    /**
     * @param  array<string, string>  $seleccion
     * @return array<string, array{etiqueta: string, opciones: array<int|string, string>}>
     */
    private function catalogosEquipo(array $seleccion): array
    {
        $equipos = Equipo::query();
        $campos = [];
        foreach ([
            'categoria' => ['Categoría', Categoria::class, 'categoria_id'],
            'tipo' => ['Tipo de equipo', TipoEquipo::class, 'tipo_equipo_id'],
            'marca' => ['Marca', Marca::class, 'marca_id'],
            'departamento' => ['Departamento de procedencia', Departamento::class, 'departamento_id'],
        ] as $clave => [$etiqueta, $modelo, $columna]) {
            $opciones = $modelo::whereIn('id', (clone $equipos)->select($columna))->orderBy('nombre')->pluck('nombre', 'id')->all();
            $campos[$clave] = compact('etiqueta', 'opciones');
            if (isset($opciones[$seleccion[$clave] ?? ''])) {
                $equipos->where($columna, $seleccion[$clave]);
            }
        }

        return $campos;
    }

    public function vistaPrevia(array $filtros): LengthAwarePaginator
    {
        return (new ConsultaInventario($this, $filtros))->pagina();
    }

    public function filas(array $filtros): iterable
    {
        return (new ConsultaInventario($this, $filtros))->filas();
    }

    public function periodo(array $filtros): string
    {
        return 'Inventario actual al generar el documento';
    }
}
