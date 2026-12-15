<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use App\Models\Auditoria;
use App\Models\ReportHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class HistorialReportes
{
    /** @param array<string,Reporte> $catalogo
     * @return Builder<ReportHistory>
     */
    public function visibles(User $usuario, array $catalogo, bool $propios = false): Builder
    {
        abort_unless($usuario->can('reportes.historial'), 403);
        $consulta = ReportHistory::whereIn('report_type', array_keys($catalogo));
        if ($propios || ! $usuario->can('reportes.historial-global')) {
            $consulta->where('user_id', $usuario->id);
        }
        foreach (['taller.ingresos', 'taller.servicio', 'taller.diagnostico', 'taller.pases', 'movimientos.entradas', 'movimientos.salidas',
            'movimientos.prestamos', 'movimientos.devoluciones', 'inventario.recargas', 'inventario.equipos', 'inventario.herramientas', 'inventario.insumos', 'inventario.tintas'] as $origen) {
            if (! $usuario->can($origen.'.ver')) {
                $consulta->whereJsonDoesntContain('permissions', $origen.'.ver');
            }
        }

        return $consulta;
    }

    public function obtener(User $usuario, int $id): ReportHistory
    {
        $catalogo = app(CatalogoReportes::class)->disponibles($usuario);
        $registro = $this->visibles($usuario, $catalogo)->findOrFail($id);
        abort_unless($usuario->can($registro->permissions), 403);

        return $registro;
    }

    /** @param array<string,string> $filtros
     * @param  array<string,mixed>  $opciones
     */
    public function iniciar(User $usuario, Reporte $reporte, string $formato, array $filtros, array $opciones): ReportHistory
    {
        $permisos = $reporte->permisosOrigen;
        if ($reporte->clave === 'movimientos.historial') {
            foreach (OpcionesMovimiento::origenesHistorial($usuario) as $tipo => $origen) {
                if (! isset($filtros['movimiento']) || $tipo === $filtros['movimiento']) {
                    $permisos[] = $origen.'.ver';
                }
            }
        }

        return ReportHistory::create([
            'user_id' => $usuario->id, 'author' => $usuario->name, 'report_type' => $reporte->clave, 'format' => $formato,
            'filters' => $filtros, 'options' => $opciones, 'permissions' => array_values(array_unique($permisos)), 'status' => 'pendiente',
        ]);
    }

    public function terminar(ReportHistory $registro, ?int $cantidad, ?string $archivo = null): void
    {
        DB::transaction(function () use ($registro, $cantidad, $archivo): void {
            $registro->update(['status' => $cantidad === null ? 'fallido' : 'generado', 'record_count' => $cantidad,
                'generated_at' => $cantidad === null ? null : now(), 'file_path' => $archivo]);
            $this->auditar($registro, 'reporte_'.$registro->status);
        });
    }

    public function descargable(ReportHistory $registro, Reporte $reporte, User $usuario): bool
    {
        if ($registro->status !== 'generado' || ! $registro->file_path || ! $usuario->can('reportes.descargar')
            || ! in_array($registro->format, $reporte->formatosPara($registro->filters), true)
            || ! $usuario->can($registro->permissions)) {
            return false;
        }
        foreach ($registro->permissions as $permiso) {
            if (str_ends_with($permiso, '.ver') && ! $usuario->can(substr($permiso, 0, -4).'.exportar')) {
                return false;
            }
        }
        if ($registro->report_type === 'administrativos.auditoria' && array_intersect(['antes', 'despues'], array_keys($registro->options['columnas'])) && ! $usuario->can('auditoria.detalle')) {
            return false;
        }
        if (($registro->options['super'] ?? false) && ! $usuario->esSuperadministradorActivo()) {
            return false;
        }

        return Storage::disk('local')->exists($registro->file_path);
    }

    public function auditar(ReportHistory $registro, string $accion): void
    {
        Auditoria::create(['modelo' => ReportHistory::class, 'registro_id' => $registro->id, 'accion' => $accion,
            'usuario_id' => auth()->id(), 'ip_address' => request()->ip(),
            'valores_nuevos' => ['reporte' => $registro->report_type, 'formato' => $registro->format, 'filtros' => $registro->filters,
                'registros' => $registro->record_count, 'resultado' => $registro->status]]);
    }
}
