<?php

declare(strict_types=1);

namespace App\Services\Administracion\Permisos;

use App\Models\User;
use App\Services\Compartido\EncabezadoExportacion;
use App\Services\Taller\ConfiguracionTaller;

final class CatalogoPermisos
{
    public const DELEGACION = 'permisos.individuales.gestionar';

    private const INVENTARIO = ['ver', 'detalle', 'historial', 'crear', 'editar', 'activar', 'desactivar', 'exportar'];

    private const MOVIMIENTOS = ['ver', 'registrar', 'exportar'];

    private const CATALOGOS = ['ver', 'crear', 'editar', 'activar', 'desactivar', 'exportar'];

    private const MODULOS = [
        'dashboard' => ['Panel principal', ['ver']],
        'inventario.equipos' => ['Equipos tecnológicos', self::INVENTARIO],
        'inventario.herramientas' => ['Herramientas', self::INVENTARIO],
        'inventario.insumos' => ['Insumos', self::INVENTARIO],
        'inventario.tintas' => ['Tintas', self::INVENTARIO],
        'inventario.recargas' => ['Recargas de tinta', self::MOVIMIENTOS],
        'movimientos.entradas' => ['Entradas', self::MOVIMIENTOS],
        'movimientos.salidas' => ['Salidas', self::MOVIMIENTOS],
        'movimientos.prestamos' => ['Préstamos', self::MOVIMIENTOS],
        'movimientos.devoluciones' => ['Devoluciones', self::MOVIMIENTOS],
        'catalogos.categorias' => ['Categorías', self::CATALOGOS],
        'catalogos.tipos-equipo' => ['Tipos de equipo', [...self::CATALOGOS, 'vincular-categoria']],
        'catalogos.marcas' => ['Marcas', [...self::CATALOGOS, 'vincular-categoria']],
        'catalogos.departamentos' => ['Departamentos', self::CATALOGOS],
        'catalogos.unidades-medida' => ['Unidades de medida', self::CATALOGOS],
        'historial.movimientos' => ['Historial de movimientos', ['ver', 'detalle', 'exportar']],
        'taller.ingresos' => ['Ingresos de Taller', [
            'ver', 'detalle', 'crear', 'editar', 'emitir', 'adjuntar-firma', 'vincular-equipo',
            'dar-alta-equipo', 'imprimir', 'descargar-firmado', 'exportar',
        ]],
        'taller.servicio' => ['Servicio de Taller', ['ver', 'crear', 'editar', 'decidir-diagnostico', 'imprimir', 'exportar']],
        'taller.diagnostico' => ['Diagnósticos de Taller', ['ver', 'crear', 'editar', 'imprimir', 'exportar']],
        'taller.pases' => ['Pases de salida de Taller', ['ver', 'crear', 'editar', 'historial', 'imprimir', 'exportar']],
        'reportes' => ['Reportes', [
            'ver', 'inventario', 'movimientos', 'taller', 'departamentos', 'administrativos', 'auditoria',
            'pdf', 'excel', 'historial', 'historial-global', 'descargar',
        ]],
        'usuarios' => ['Usuarios', [
            'ver', 'exportar', 'crear', 'editar', 'activar', 'desactivar', 'cambiar-contrasena', 'gestionar-roles',
        ]],
        'auditoria' => ['Auditoría del sistema', ['ver', 'detalle', 'exportar']],
        'configuracion.encabezado-exportacion' => ['Diseño de exportaciones', ['editar']],
        'configuracion.taller' => ['Configuración del taller', ['editar']],
        'roles' => ['Roles y permisos', ['gestionar']],
        'permisos.individuales' => ['Permisos individuales', ['gestionar']],
    ];

    private const ACCIONES = [
        'reportes.ver' => ['Acceder a Reportes', 'Abrir el catálogo de reportes.'],
        'reportes.inventario' => ['Inventario', 'Consultar reportes de inventario.'],
        'reportes.movimientos' => ['Movimientos', 'Consultar reportes de movimientos.'],
        'reportes.taller' => ['Taller', 'Consultar reportes de taller.'],
        'reportes.departamentos' => ['Departamentos', 'Consultar reportes por departamento.'],
        'reportes.administrativos' => ['Administrativos', 'Consultar reportes administrativos.'],
        'reportes.auditoria' => ['Auditoría', 'Consultar reportes de auditoría.'],
        'reportes.pdf' => ['Exportar PDF', 'Generar reportes en PDF.'],
        'reportes.excel' => ['Exportar Excel', 'Generar reportes en Excel.'],
        'reportes.historial' => ['Historial propio', 'Consultar los reportes generados por la propia cuenta.'],
        'reportes.historial-global' => ['Historial global', 'Consultar reportes generados por otros usuarios.'],
        'reportes.descargar' => ['Descargar archivos', 'Descargar documentos autorizados del historial.'],
        'ver' => ['Consultar', 'Abrir la página y consultar los datos de %s.'],
        'detalle' => ['Ver detalle', 'Consultar la ficha completa de un registro de %s.'],
        'historial' => ['Consultar historial', 'Revisar el historial de %s.'],
        'crear' => ['Crear', 'Crear registros en %s.'],
        'registrar' => ['Registrar', 'Guardar operaciones en %s.'],
        'editar' => ['Editar', 'Modificar registros existentes en %s.'],
        'activar' => ['Activar', 'Habilitar registros inactivos en %s.'],
        'desactivar' => ['Desactivar', 'Deshabilitar registros activos en %s.'],
        'exportar' => ['Exportar listado', 'Descargar el listado de %s en Excel o CSV, imprimirlo o guardarlo como PDF.'],
        'vincular-categoria' => ['Vincular a categoría', 'Asociar registros existentes de %s a una categoría.'],
        'imprimir' => ['Imprimir documento', 'Abrir un documento de %s para imprimirlo.'],
        'emitir' => ['Emitir hoja de ingreso', 'Emitir una hoja de ingreso nueva o desde un borrador.'],
        'adjuntar-firma' => ['Adjuntar ingreso firmado', 'Cargar el archivo de la hoja de ingreso firmada.'],
        'descargar-firmado' => ['Descargar ingreso firmado', 'Descargar el archivo firmado de la hoja de ingreso.'],
        'vincular-equipo' => ['Vincular equipo', 'Asociar un equipo del inventario a un ingreso de Taller.'],
        'dar-alta-equipo' => ['Dar de alta equipo', 'Crear un equipo en inventario a partir de un ingreso de Taller.'],
        'decidir-diagnostico' => ['Decidir si requiere diagnóstico', 'Guardar o cambiar la decisión de diagnóstico en Atención de Taller.'],
        'cambiar-contrasena' => ['Cambiar contraseña', 'Establecer una contraseña para otra cuenta autorizada.'],
        'gestionar-roles' => ['Gestionar roles de usuarios', 'Asignar, cambiar o retirar el rol de una cuenta.'],
        'roles.gestionar' => ['Gestionar permisos de roles', 'Consultar y modificar los permisos generales de los roles configurables.'],
        EncabezadoExportacion::PERMISO => ['Editar diseño de exportaciones', 'Consultar, modificar y restablecer la presentación institucional de las exportaciones.'],
        ConfiguracionTaller::PERMISO => ['Editar configuración del taller', 'Actualizar el encabezado, los datos del firmante y los consecutivos del taller.'],
        self::DELEGACION => ['Gestionar permisos individuales', 'Consultar, asignar, retirar o restablecer permisos directos dentro del ámbito autorizado.'],
        'movimientos.devoluciones.registrar' => ['Registrar devolución', 'Registrar devoluciones totales o parciales.'],
        'taller.ingresos.crear' => ['Crear ingreso', 'Registrar un ingreso de Taller o guardar un borrador nuevo.'],
        'taller.ingresos.editar' => ['Editar ingreso', 'Actualizar un borrador o corregir un ingreso editable.'],
    ];

    /**
     * @return array<string, array{modulo: string, nombre: string, descripcion: string, requiere: list<string>, alcance: string}>
     */
    public static function todos(): array
    {
        static $permisos = [];
        if ($permisos !== []) {
            return $permisos;
        }

        foreach (self::MODULOS as $prefijo => [$modulo, $acciones]) {
            foreach ($acciones as $accion) {
                $clave = $prefijo.'.'.$accion;
                [$nombre, $descripcion] = self::ACCIONES[$clave] ?? self::ACCIONES[$accion];
                $requiere = $accion !== 'ver' && in_array('ver', $acciones, true) ? [$prefijo.'.ver'] : [];
                if ($accion === 'historial' && in_array('detalle', $acciones, true)) {
                    $requiere[] = $prefijo.'.detalle';
                }
                if ($clave === 'taller.ingresos.dar-alta-equipo') {
                    $requiere[] = 'inventario.equipos.ver';
                    $requiere[] = 'inventario.equipos.crear';
                }

                $permisos[$clave] = [
                    'modulo' => $modulo,
                    'nombre' => $nombre,
                    'descripcion' => sprintf($descripcion, $modulo),
                    'requiere' => $requiere,
                    'alcance' => match (true) {
                        in_array($clave, ['roles.gestionar', 'usuarios.gestionar-roles'], true) => 'exclusivo',
                        $clave === self::DELEGACION => 'delegacion',
                        in_array($clave, ['reportes.administrativos', 'reportes.auditoria', 'reportes.historial-global'], true) => 'administrativo',
                        in_array($prefijo, ['usuarios', 'auditoria'], true) => 'administrativo',
                        default => 'operativo',
                    },
                ];
            }
        }

        return $permisos;
    }

    public static function puedeAbrirCatalogo(string $tipo): bool
    {
        $usuario = auth()->user();

        return in_array($tipo, ['marca', 'tipo_equipo'], true)
            ? $usuario->can(self::catalogoRapido($tipo, true))
            : $usuario->can(self::catalogoRapido($tipo));
    }

    public static function catalogoRapido(string $tipo, bool $vincular = false): string
    {
        $modulo = match ($tipo) {
            'tipo_equipo' => 'tipos-equipo',
            'marca' => 'marcas',
            'categoria' => 'categorias',
            'departamento' => 'departamentos',
            'unidad_medida' => 'unidades-medida',
            default => abort(422),
        };

        return 'catalogos.'.$modulo.($vincular ? '.vincular-categoria' : '.crear');
    }

    /** @return list<string> */
    public static function asignables(string $rol, bool $individual = false): array
    {
        $alcances = match ($rol) {
            User::ROL_ADMINISTRADOR => $individual ? ['operativo', 'administrativo', 'delegacion'] : ['operativo', 'administrativo'],
            User::ROL_TECNICO => ['operativo'],
            default => [],
        };

        return array_keys(array_filter(self::todos(), fn (array $permiso): bool => in_array($permiso['alcance'], $alcances, true)));
    }
}
