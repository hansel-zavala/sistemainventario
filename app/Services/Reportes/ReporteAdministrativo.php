<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use App\Models\Auditoria;
use App\Models\User;
use App\Services\Administracion\Auditorias\AuditoriasTable;
use App\Services\Administracion\Usuarios\UsuariosTable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final readonly class ReporteAdministrativo extends Reporte implements ReporteExportable
{
    private const EVENTOS = [
        'inicio_sesion_exitoso', 'inicio_sesion_fallido', 'bloqueo_login', 'cierre_sesion',
        'sesion_vencida', 'recuperacion_solicitada', 'codigo_recuperacion_verificado', 'contrasena_restablecida',
    ];

    private const GRUPOS = [
        'usuario' => 'Usuario responsable', 'modulo' => 'Módulo', 'accion' => 'Tipo de operación', 'dia' => 'Día',
    ];

    private const CAMPOS_PERMITIDOS = [
        'name' => 'Nombre', 'nombre' => 'Nombre', 'rol' => 'Rol', 'activo' => 'Activo',
        'nombre_singular' => 'Singular', 'nombre_plural' => 'Plural', 'abreviatura' => 'Abreviatura',
        'aplica_a' => 'Aplicación', 'tipo_control' => 'Control', 'codigo_interno' => 'Código interno',
        'numero_inventario' => 'Inventario', 'modelo' => 'Modelo', 'marca' => 'Marca', 'color' => 'Color',
        'tipo_equipo' => 'Tipo de equipo', 'tipo_aparato' => 'Tipo de aparato', 'estado_fisico' => 'Estado físico',
        'departamento_nombre' => 'Departamento', 'departamento' => 'Departamento', 'folio' => 'Folio',
        'cantidad_actual' => 'Cantidad actual', 'cantidad_minima' => 'Cantidad mínima',
        'diagnostico_requerido' => 'Diagnóstico requerido', 'categoria_id' => 'ID de categoría',
        'marca_id' => 'ID de marca', 'tipo_equipo_id' => 'ID de tipo', 'departamento_id' => 'ID de departamento',
        'unidad_medida_id' => 'ID de unidad',
    ];

    /** @return array<string, string> */
    public static function titulos(): array
    {
        return self::titulosPorClave(self::definiciones(), 'administrativos.');
    }

    /**
     * @param  array<string, string>  $cambios
     * @return array<string, array{0: string, ...}>
     */
    private static function definiciones(array $cambios = []): array
    {
        return [
            'auditoria' => ['Auditoría del sistema', 'Consulta las acciones registradas y los cambios que puedes ver.', 'shield', 'auditoria', [
                ...AuditoriasTable::COLUMNS, ...$cambios,
            ]],
            'actividad' => ['Actividad por usuario', 'Revisa las operaciones por responsable, módulo, acción o día. La agrupación predeterminada es por usuario.', 'history', 'auditoria', [
                'grupo' => 'Grupo', 'operaciones' => 'Operaciones del grupo', ...AuditoriasTable::COLUMNS,
            ]],
            'accesos' => ['Accesos al sistema', 'Consulta inicios de sesión exitosos y fallidos, bloqueos, cierres y recuperación de acceso.', 'entry', 'auditoria', [
                'fecha' => 'Fecha y hora', 'registro' => 'Cuenta asociada', 'accion' => 'Evento', 'responsable' => 'Responsable',
            ]],
            'usuarios' => ['Usuarios registrados', 'Filtra las cuentas visibles por fecha de registro, rol y estado.', 'users', 'usuarios', [
                ...UsuariosTable::COLUMNS, 'fecha' => 'Fecha de registro',
            ]],
        ];

    }

    /** @return list<self> */
    public static function catalogo(User $usuario): array
    {
        if (! $usuario->puedeAdministrarSistema()) {
            return [];
        }

        $cambios = $usuario->can('auditoria.detalle') ? ['antes' => 'Valores anteriores', 'despues' => 'Valores nuevos'] : [];
        $definiciones = self::definiciones($cambios);
        $reportes = [];
        foreach ($definiciones as $clave => [$nombre, $descripcion, $icono, $origen, $columnas]) {
            $permisos = $origen === 'auditoria' ? ['reportes.auditoria', 'auditoria.ver'] : ['usuarios.ver'];
            $reportes[] = new self('administrativos.'.$clave, $nombre, $descripcion, 'administrativos', $icono, $permisos, $columnas,
                palabrasClave: array_values($columnas), formatos: self::formatosAutorizados($usuario, [$origen]), historico: true);
        }

        return $reportes;
    }

    public function filtros(array $seleccion): array
    {
        $campo = static fn (string $etiqueta, array $opciones): array => compact('etiqueta', 'opciones');
        if ($this->clave === 'administrativos.usuarios') {
            return [
                'rol' => $campo('Rol', UsuariosTable::rolesFiltrables()),
                'estado' => $campo('Estado', ['activo' => 'Activo', 'inactivo' => 'Inactivo']),
            ];
        }

        $accesos = $this->clave === 'administrativos.accesos';
        $ids = $accesos ? Auditoria::where('modelo', 'autenticacion')->select('registro_id') : Auditoria::select('usuario_id');
        $usuarios = User::whereIn('id', $ids)->orderBy('name')->orderBy('id')->pluck('name', 'id')->all();
        if ($accesos) {
            return [
                'cuenta' => $campo('Cuenta asociada', ['anonimo' => 'Evento anónimo'] + $usuarios),
                'accion' => $campo('Evento', array_intersect_key(AuditoriasTable::ACCIONES, array_flip(self::EVENTOS))),
            ];
        }

        $campos = [
            'usuario' => $campo('Usuario responsable', $usuarios),
            'modulo' => $campo('Módulo', AuditoriasTable::MODULOS),
            'accion' => $campo('Tipo de acción', AuditoriasTable::ACCIONES + ['eliminacion' => 'Eliminación']),
        ];
        if ($this->clave === 'administrativos.actividad') {
            $campos['agrupar'] = $campo('Agrupar por', self::GRUPOS);
        }

        return $campos;
    }

    /** @param array<string, string> $filtros
     * @return Builder<Auditoria>|Builder<User>
     */
    private function query(array $filtros): Builder
    {
        if ($this->clave === 'administrativos.usuarios') {
            return app(UsuariosTable::class)->query($filtros)->addSelect('created_at');
        }

        $accesos = $this->clave === 'administrativos.accesos';
        $consulta = app(AuditoriasTable::class)->query([
            'desde' => $filtros['desde'] ?? '', 'hasta' => $filtros['hasta'] ?? '',
            'filtroModulo' => $accesos ? 'autenticacion' : ($filtros['modulo'] ?? ''),
            'filtroUsuario' => $filtros['usuario'] ?? '', 'filtroAccion' => $filtros['accion'] ?? '',
        ]);
        if ($accesos && isset($filtros['cuenta'])) {
            if ($filtros['cuenta'] === 'anonimo') {
                $consulta->whereNull('registro_id');
            } else {
                $consulta->where('registro_id', (int) $filtros['cuenta']);
            }
        }
        if (isset($this->columnas['antes'])) {
            $consulta->addSelect('valores_anteriores', 'valores_nuevos');
        }
        if ($this->clave === 'administrativos.actividad') {
            $grupo = match ($filtros['agrupar'] ?? 'usuario') {
                'modulo' => 'modelo', 'accion' => 'accion', 'dia' => 'DATE(created_at)', 'usuario' => 'usuario_id',
            };
            $consulta->selectRaw("COUNT(*) OVER (PARTITION BY $grupo) as operaciones")
                ->reorder()->orderByRaw($grupo.($grupo === 'DATE(created_at)' ? ' DESC' : ' ASC'))
                ->orderByDesc('created_at')->orderByDesc('id');
        }

        return $consulta;
    }

    /** @param array<string, mixed>|null $valores */
    private static function cambios(?array $valores): ?string
    {
        $partes = [];
        foreach (self::CAMPOS_PERMITIDOS as $campo => $nombre) {
            if (! array_key_exists($campo, $valores ?? [])) {
                continue;
            }
            $valor = $valores[$campo];
            if (is_array($valor) || is_object($valor)) {
                continue;
            }
            $texto = is_bool($valor) ? ($valor ? 'Sí' : 'No') : ($valor ?? 'Sin valor');
            $partes[] = $nombre.' = '.$texto;
        }

        return $partes === [] ? null : implode(' · ', $partes);
    }

    /** @return array<string, string|int|null> */
    private function fila(Auditoria|User $registro, string $agrupar): array
    {
        if ($registro instanceof User) {
            return [...UsuariosTable::values($registro), 'fecha' => $registro->created_at?->format('d/m/Y H:i:s')];
        }

        $fila = AuditoriasTable::values($registro);
        if (isset($this->columnas['antes'])) {
            $permitido = $registro->modelo !== 'autenticacion' && $registro->accion !== 'cambio_contrasena';
            $fila['antes'] = $permitido ? self::cambios($registro->valores_anteriores) : null;
            $fila['despues'] = $permitido ? self::cambios($registro->valores_nuevos) : null;
        }
        if ($this->clave === 'administrativos.actividad') {
            $fila['grupo'] = match ($agrupar) {
                'usuario' => $registro->usuario_id === null ? 'Sin responsable autenticado' : $fila['responsable'].' (#'.$registro->usuario_id.')',
                'dia' => $registro->created_at?->format('d/m/Y'),
                'modulo', 'accion' => $fila[$agrupar],
            };
            $fila['operaciones'] = (int) $registro->operaciones;
        }

        return $fila;
    }

    public function totales(array $filtros): array
    {
        if ($this->clave !== 'administrativos.actividad') {
            return [];
        }

        $resumen = $this->query($filtros)->reorder()->toBase()
            ->select([])->selectRaw('COUNT(DISTINCT usuario_id) as usuarios, COUNT(DISTINCT modelo) as modulos, COUNT(DISTINCT accion) as acciones')
            ->first();

        return ['Responsables' => (int) $resumen->usuarios, 'Módulos' => (int) $resumen->modulos, 'Tipos de operación' => (int) $resumen->acciones];
    }

    public function vistaPrevia(array $filtros): LengthAwarePaginator
    {
        return $this->query($filtros)->paginate(15)->through(fn (Auditoria|User $registro): array => $this->fila($registro, $filtros['agrupar'] ?? 'usuario'));
    }

    public function filas(array $filtros): iterable
    {
        return $this->query($filtros)->lazy(500)->map(fn (Auditoria|User $registro): array => $this->fila($registro, $filtros['agrupar'] ?? 'usuario'));
    }
}
