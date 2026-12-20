<?php

declare(strict_types=1);

namespace App\Services\Notificaciones;

use App\Models\Tinta;
use App\Models\User;
use App\Services\Movimientos\Prestamos\PrestamosTable;
use App\Services\Reportes\ConsultaInventario;
use App\Services\Taller\Ingresos\IngresosTallerTable;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AlertasAutomaticas
{
    private const FUENTES = [
        'herramientas' => 'Stock de herramientas',
        'insumos' => 'Stock de insumos',
        'tintas' => 'Stock de tintas',
        'prestamos' => 'Préstamos vencidos',
        'taller' => 'Mantenimientos pendientes',
    ];

    /** @return array<string, string> */
    public function opciones(User $usuario): array
    {
        return array_filter(self::FUENTES, fn (string $fuente): bool => $this->autorizado($usuario, $fuente), ARRAY_FILTER_USE_KEY)
            + ['operaciones' => 'Guardar nuevas operaciones en el historial', 'emergentes' => 'Mostrar avisos emergentes de alertas nuevas'];
    }

    private function autorizado(User $usuario, string $fuente): bool
    {
        $permisos = config("dashboard.permisos.$fuente");

        return $usuario->activo && ! empty($permisos) && $usuario->can($permisos);
    }

    /** @return MorphMany<DatabaseNotification, User> */
    public function visibles(User $usuario, bool $pendientes = false): MorphMany
    {
        $excluir = [];
        foreach (array_keys(self::FUENTES) as $fuente) {
            $permitido = $this->autorizado($usuario, $fuente);
            if (! $permitido || ! $usuario->recibeNotificacion($fuente)) {
                $excluir[] = "alerta:$fuente";
            }
            if ($pendientes || ! $permitido) {
                $excluir[] = "resuelta:$fuente";
            }
        }

        $consulta = $pendientes ? $usuario->unreadNotifications() : $usuario->notifications();
        $consulta->whereNotIn('type', $excluir);

        return $consulta;
    }

    public function generar(): void
    {
        $datos = [];
        foreach (User::query()->where('activo', true)->with(['roles', 'permissions'])->lazyById(100) as $usuario) {
            $this->sincronizar($usuario, $datos);
        }
    }

    /** @param array<string, array<int, array{title: string, message: string, folio?: string}>> $datos */
    public function sincronizar(User $usuario, array &$datos = []): void
    {
        $fuentes = [];
        foreach (array_keys(self::FUENTES) as $fuente) {
            if ($usuario->recibeNotificacion($fuente) && $this->autorizado($usuario, $fuente)) {
                $datos[$fuente] ??= $this->consultar($fuente);
                $fuentes["alerta:$fuente"] = $datos[$fuente];
            }
        }
        if (! $fuentes) {
            return;
        }

        DB::transaction(function () use ($usuario, $fuentes): void {
            // La campana y el proceso programado pueden coincidir para la misma cuenta.
            User::query()->lockForUpdate()->findOrFail($usuario->id);
            $activas = $usuario->notifications()->whereIn('type', array_keys($fuentes))->get();
            foreach ($activas as $aviso) {
                $id = $aviso->data['origen'];
                $actual = $fuentes[$aviso->type][$id] ?? null;
                if ($actual === null) {
                    $aviso->update(['type' => str_replace('alerta:', 'resuelta:', $aviso->type)]);

                    continue;
                }

                $aviso->fill(['data' => ['origen' => $id, ...$actual]]);
                if ($aviso->isDirty('data')) {
                    $aviso->save();
                }
                unset($fuentes[$aviso->type][$id]);
            }

            foreach ($fuentes as $tipo => $avisos) {
                foreach ($avisos as $id => $aviso) {
                    $usuario->notifications()->create([
                        'id' => (string) Str::orderedUuid(),
                        'type' => $tipo,
                        'data' => ['origen' => $id, ...$aviso],
                    ]);
                }
            }
        }, 3);
    }

    /** @return array<int, array{title: string, message: string, folio?: string}> */
    private function consultar(string $fuente): array
    {
        $avisos = [];
        if ($fuente === 'prestamos') {
            $vencidos = app(PrestamosTable::class)->query(['filtroEstado' => 'vencido'])->withoutEagerLoads();
            foreach ($vencidos->get(['id', 'fecha_prevista_devolucion']) as $prestamo) {
                $avisos[$prestamo->id] = [
                    'title' => 'Préstamo vencido',
                    'message' => "Préstamo #{$prestamo->id} · Devolución prevista el ".$prestamo->fecha_prevista_devolucion->format('d/m/Y H:i').'.',
                ];
            }

            return $avisos;
        }

        if ($fuente === 'taller') {
            $ingresos = app(IngresosTallerTable::class)->query(['estadoAtencion' => 'emitidos_sin_pase'], true)
                ->whereLike('ingresos_taller.motivo', '%mantenimiento%');
            foreach ($ingresos->get() as $ingreso) {
                $avisos[$ingreso->id] = [
                    'title' => 'Mantenimiento pendiente',
                    'folio' => $ingreso->folio,
                    'message' => "Ingreso {$ingreso->folio} · {$ingreso->tipo_equipo} sin pase de salida.",
                ];
            }

            return $avisos;
        }

        foreach (ConsultaInventario::existenciasBajas($fuente)->withoutEagerLoads()->get() as $articulo) {
            $tinta = $articulo instanceof Tinta;
            $nombre = $tinta ? $articulo->nombre.' · '.$articulo->color : $articulo->nombre;
            $saldo = (float) ($tinta ? $articulo->existencia_equivalente : $articulo->cantidad_actual);
            $minimo = (float) ($tinta ? $articulo->stock_minimo_botellas : $articulo->stock_minimo);
            $avisos[$articulo->id] = [
                'title' => $saldo === 0.0 ? 'Sin existencias' : 'Stock mínimo',
                'message' => ucfirst($fuente)." · $nombre · Saldo $saldo · Mínimo $minimo".($tinta ? ' botellas equivalentes' : '').'.',
            ];
        }

        return $avisos;
    }
}
