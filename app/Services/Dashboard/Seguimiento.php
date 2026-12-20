<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Models\Tinta;
use App\Models\User;
use App\Services\Administracion\Auditorias\AuditoriasTable;
use App\Services\Administracion\Usuarios\UsuariosTable;
use App\Services\Taller\Ingresos\IngresosTallerTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Spatie\Permission\Models\Role;

final class Seguimiento
{
    /**
     * @param  list<string>  $fuentes
     * @param  array<string, array<string, int>|null>  $datos
     * @param  array<string, array{articulos: list<Model>}|null>  $bajas
     * @return list<array{int, string, string, string}>|null
     */
    public function alertas(array $fuentes, array $datos, array $bajas): ?array
    {
        $alertas = [];
        try {
            foreach ($fuentes as $tipo) {
                if ($tipo === 'prestamos') {
                    $prestamos = $datos['prestamos'];
                    if ($prestamos === null) {
                        return null;
                    }
                    if ($prestamos['vencidos']) {
                        $alertas[] = [0, 'Préstamos vencidos', $prestamos['vencidos'].' fuera de plazo', route('movimientos.prestamos', ['filtroEstado' => 'vencido'])];
                    }
                    if ($prestamos['total']) {
                        $alertas[] = [2, 'Préstamos por devolver', $prestamos['total'].' en total · '.$prestamos['parciales'].' con devolución parcial', route('movimientos.prestamos', ['filtroEstado' => 'activo'])];
                    }
                } elseif ($tipo === 'taller') {
                    $taller = $datos['taller'];
                    if ($taller === null) {
                        return null;
                    }
                    if ($taller['total']) {
                        $alertas[] = [1, 'Atención técnica', $taller['sin_iniciar'].' sin iniciar · '.($taller['total'] - $taller['sin_iniciar']).' en curso', route('taller.atencion.index', ['estadoAtencion' => 'emitidos_sin_pase'])];
                    }
                    $firmas = app(IngresosTallerTable::class)->query(['filtroEstado' => 'pendiente'])->count();
                    if ($firmas) {
                        $alertas[] = [2, 'Firma pendiente', 'Documentos de ingreso · '.$firmas, route('taller.ingresos.index', ['filtroEstado' => 'pendiente'])];
                    }
                } else {
                    if (! isset($bajas[$tipo])) {
                        return null;
                    }
                    foreach ($bajas[$tipo]['articulos'] as $item) {
                        $actual = (float) ($item instanceof Tinta ? $item->existencia_equivalente : $item->cantidad_actual);
                        $minimo = (float) ($item instanceof Tinta ? $item->stock_minimo_botellas : $item->stock_minimo);
                        $unidad = $item instanceof Tinta
                            ? ($actual === 1.0 ? 'botella equivalente' : 'botellas equivalentes')
                            : ($actual === 1.0 ? $item->unidadMedida?->nombre_singular : $item->unidadMedida?->nombre_plural);
                        $estado = $actual === 0.0 ? 'Sin existencias' : 'Existencias bajas';
                        $nombre = $item instanceof Tinta ? $item->nombre.' · '.$item->color : $item->nombre;
                        $alertas[] = [$actual === 0.0 ? 0 : 1, $nombre,
                            $estado.' · '.ucfirst($tipo)." · $actual $unidad · mínimo $minimo", route('inventario.'.$tipo)];
                    }
                }
            }
        } catch (QueryException $error) {
            report($error);

            return null;
        }

        usort($alertas, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return $alertas;
    }

    /**
     * @param  list<string>  $fuentes
     * @return array<string, int>|null
     */
    public function administracion(array $fuentes): ?array
    {
        $resumen = [];
        try {
            if (in_array('usuarios', $fuentes, true)) {
                $usuarios = app(UsuariosTable::class)->query([])->reorder()->toBase()->select([])
                    ->selectRaw('COUNT(CASE WHEN activo THEN 1 END) as activos, COUNT(CASE WHEN NOT activo THEN 1 END) as inactivos')->first();
                $resumen = (array) $usuarios;
            }
            if (in_array('auditoria', $fuentes, true)) {
                $inicio = today()->toImmutable();
                $resumen['auditoria'] = app(AuditoriasTable::class)->query([])
                    ->where('created_at', '>=', $inicio)->where('created_at', '<', $inicio->addDay())
                    ->whereIn('modelo', [User::class, Role::class, 'autenticacion'])->count();
            }
        } catch (QueryException $error) {
            report($error);

            return null;
        }

        return $resumen;
    }
}
