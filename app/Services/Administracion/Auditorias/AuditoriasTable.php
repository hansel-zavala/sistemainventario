<?php

namespace App\Services\Administracion\Auditorias;

use App\Models\Auditoria;
use App\Models\Categoria;
use App\Models\Departamento;
use App\Models\DiagnosticoTaller;
use App\Models\Equipo;
use App\Models\Herramienta;
use App\Models\IngresoTaller;
use App\Models\Insumo;
use App\Models\Marca;
use App\Models\PaseSalida;
use App\Models\ReportHistory;
use App\Models\ServicioTaller;
use App\Models\Tinta;
use App\Models\TipoEquipo;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\Compartido\RangoFechas;
use App\Services\Movimientos\MovimientosTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class AuditoriasTable
{
    public const COLUMNS = ['fecha' => 'Fecha', 'responsable' => 'Responsable', 'modulo' => 'Módulo', 'registro' => 'Registro', 'accion' => 'Acción'];

    public const MODULOS = [
        'diseno_exportaciones' => 'Diseño de exportaciones',
        'titulos_taller' => 'Títulos de Taller',
        'respaldos' => 'Respaldos y recuperación',
        ReportHistory::class => 'Reportes',
        'autenticacion' => 'Autenticación',
        User::class => 'Usuarios',
        Role::class => 'Roles y permisos',
        Equipo::class => 'Equipos tecnológicos',
        IngresoTaller::class => 'Ingresos de taller',
        ServicioTaller::class => 'Hojas de servicio',
        DiagnosticoTaller::class => 'Diagnósticos técnicos',
        PaseSalida::class => 'Pases de salida',
        Herramienta::class => 'Herramientas',
        Insumo::class => 'Insumos',
        Tinta::class => 'Tinta',
        Categoria::class => 'Categorías',
        Marca::class => 'Marcas',
        TipoEquipo::class => 'Tipos de equipo',
        Departamento::class => 'Departamentos',
        UnidadMedida::class => 'Unidades de medida',
    ];

    public const ACCIONES_ACCESO = [
        'cambio_rol' => 'Cambio de rol',
        'permisos_rol' => 'Modificación de permisos del rol',
        'asignacion_individual' => 'Asignación de permisos individuales',
        'retiro_individual' => 'Retiro de permisos individuales',
        'cambio_permisos_individuales' => 'Asignación y retiro de permisos individuales',
        'restablecimiento_individual' => 'Restablecimiento de permisos individuales',
    ];

    public const ACCIONES = [
        'restablecer_diseno' => 'Restablecimiento del diseño',
        'restablecer_titulos' => 'Restablecimiento de títulos',
        'cargar_logo' => 'Carga del logo',
        'reemplazar_logo' => 'Reemplazo del logo',
        'eliminar_logo' => 'Eliminación del logo',
        'configurar_respaldos' => 'Configuración de respaldos',
        'generar_respaldo' => 'Generación de respaldo',
        'verificar_respaldo' => 'Verificación de respaldo',
        'descargar_respaldo' => 'Descarga de respaldo',
        'analizar_solicitado' => 'Análisis solicitado',
        'analisis_completado' => 'Análisis completado',
        'analizar_fallido' => 'Análisis fallido',
        'recuperacion_denegada' => 'Recuperación denegada',
        'restaurar_solicitado' => 'Recuperación solicitada',
        'respaldo_preventivo' => 'Respaldo preventivo',
        'restauracion_completada' => 'Recuperación completada',
        'restaurar_fallido' => 'Recuperación fallida',
        'reporte_generado' => 'Reporte generado',
        'reporte_fallido' => 'Generación fallida',
        'reporte_descargado' => 'Descarga de original',
        'creacion' => 'Creación',
        'actualizacion' => 'Actualización',
        'activacion' => 'Activación',
        'desactivacion' => 'Desactivación',
        ...self::ACCIONES_ACCESO,
        'cambio_contrasena' => 'Cambio de contraseña',
        'inicio_sesion_exitoso' => 'Inicio de sesión exitoso',
        'inicio_sesion_fallido' => 'Inicio de sesión fallido',
        'bloqueo_login' => 'Bloqueo de inicio de sesión',
        'cierre_sesion' => 'Cierre de sesión',
        'sesion_vencida' => 'Sesión vencida',
        'recuperacion_solicitada' => 'Recuperación solicitada',
        'codigo_recuperacion_verificado' => 'Código de recuperación verificado',
        'contrasena_restablecida' => 'Contraseña restablecida',
    ];

    public static function filterRules(array $filters): array
    {
        $rules = MovimientosTable::filterRules($filters);
        unset($rules['tipoArticulo']);

        return [
            ...$rules,
            'buscar' => ['nullable', 'string', 'max:200'],
            'filtroModulo' => ['nullable', 'string', Rule::in(array_keys(self::MODULOS))],
            'filtroAccion' => ['nullable', 'string', Rule::in(array_keys(self::ACCIONES))],
            'filtroUsuario' => ['nullable', 'bail', 'integer', 'exists:users,id'],
        ];
    }

    /** @return Builder<Auditoria> */
    public function query(array $filters): Builder
    {
        $query = Auditoria::query()->select('id', 'created_at', 'usuario_id', 'modelo', 'registro_id', 'accion')
            ->addSelect('valores_nuevos->destino as nombre_destino', 'valores_nuevos->responsable as nombre_responsable')
            ->with(['usuario:id,name', 'usuarioAfectado:id,name']);
        foreach (['filtroModulo' => 'modelo', 'filtroAccion' => 'accion', 'filtroUsuario' => 'usuario_id'] as $filter => $column) {
            if (! empty($filters[$filter])) {
                $query->where($column, $filter === 'filtroUsuario' ? (int) $filters[$filter] : $filters[$filter]);
            }
        }
        RangoFechas::aplicar($query, 'created_at', $filters);

        $search = trim($filters['buscar'] ?? '');
        if ($search !== '') {
            $term = '%'.$search.'%';
            $normalized = Str::lower(Str::ascii($search));
            $modules = array_keys(array_filter(self::MODULOS, fn (string $label): bool => str_contains(Str::lower(Str::ascii($label)), $normalized)));
            $actions = array_keys(array_filter(self::ACCIONES, fn (string $label): bool => str_contains(Str::lower(Str::ascii($label)), $normalized)));

            $query->where(function (Builder $audits) use ($term, $modules, $actions): void {
                $audits->whereHas('usuario', fn (Builder $user) => $user->where('name', 'like', $term))
                    ->orWhere('accion', 'like', $term)
                    ->orWhere('modelo', 'like', $term)
                    ->orWhere('ip_address', 'like', $term)
                    ->orWhereIn('modelo', $modules)
                    ->orWhereIn('accion', $actions)
                    ->orWhere(fn (Builder $access) => $access->whereIn('accion', array_keys(self::ACCIONES_ACCESO))
                        ->where(fn (Builder $names) => $names->where('valores_nuevos->destino', 'like', $term)
                            ->orWhere('valores_nuevos->responsable', 'like', $term)))
                    ->orWhere(fn (Builder $auth) => $auth->where('modelo', 'autenticacion')
                        ->whereHas('usuarioAfectado', fn (Builder $user) => $user->where('name', 'like', $term)));
            });
        }

        $direction = ($filters['orden'] ?? MovimientosTable::DEFAULT_ORDER) === 'antiguos' ? 'asc' : 'desc';
        $query->orderBy('created_at', $direction)->orderBy('id', $direction);

        return $query;
    }

    /** @return array{fecha: string, responsable: string, modulo: string, registro: string, accion: string} */
    public static function values(Auditoria $audit): array
    {
        $authentication = $audit->modelo === 'autenticacion';
        $registro = $authentication ? ($audit->usuarioAfectado?->name ?? 'Evento anónimo') : '#'.$audit->registro_id;
        $responsable = $audit->usuario?->name ?? ($authentication ? 'Sistema / No autenticado' : 'Usuario no disponible');
        if (isset(self::ACCIONES_ACCESO[$audit->accion])) {
            $nombre = $audit->nombre_destino ?? $audit->valores_nuevos['destino'] ?? $audit->usuarioAfectado?->name;
            $responsable = $audit->nombre_responsable ?? $audit->valores_nuevos['responsable'] ?? $responsable;
            if ($nombre !== null) {
                $registro = $nombre.' (#'.$audit->registro_id.')';
            }
        }

        return [
            'fecha' => $audit->created_at?->format('d/m/Y H:i:s') ?? 'Sin fecha',
            'responsable' => $responsable,
            'modulo' => self::MODULOS[$audit->modelo] ?? class_basename($audit->modelo),
            'registro' => $registro,
            'accion' => self::ACCIONES[$audit->accion] ?? ucfirst($audit->accion),
        ];
    }

    public static function row(Auditoria $audit, array $columns): array
    {
        $values = self::values($audit);

        return array_map(fn (string $column): string => $values[$column], $columns);
    }
}
