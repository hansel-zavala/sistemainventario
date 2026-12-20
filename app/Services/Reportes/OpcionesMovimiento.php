<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use App\Models\Departamento;
use App\Models\Equipo;
use App\Models\Herramienta;
use App\Models\MovimientoInventario;
use App\Models\Prestamo;
use App\Models\RecargaTinta;
use App\Models\RecargaTintaDetalle;
use App\Models\Tinta;
use App\Models\User;
use App\Services\Movimientos\HistorialMovimientosTable;
use App\Services\Movimientos\MovimientosTable;
use App\Services\Movimientos\Salidas\SalidasTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final readonly class OpcionesMovimiento
{
    public function __construct(private string $clave) {}

    /** @return array<int, string> */
    public function usuarios(): array
    {
        $ids = match ($this->clave) {
            'movimientos.entradas', 'movimientos.salidas' => MovimientoInventario::select('registrado_por')
                ->where('tipo', $this->clave === 'movimientos.entradas' ? 'entrada' : 'salida'),
            'movimientos.prestamos' => Prestamo::select('registrado_por'),
            'movimientos.recargas' => RecargaTinta::select('realizado_por'),
            default => (new ConsultaMovimiento($this->clave, []))->query()->reorder()->select('eventos.responsable_id'),
        };

        return User::whereIn('id', $ids)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<int|string, string> */
    public function departamentos(): array
    {
        $ids = match ($this->clave) {
            'movimientos.salidas' => MovimientoInventario::select('departamento_destino_id')->where('tipo', 'salida'),
            'movimientos.prestamos' => Prestamo::select('departamento_destino_id'),
            'movimientos.devoluciones' => (new ConsultaMovimiento($this->clave, []))->query()->reorder()->select('p.departamento_destino_id'),
            'movimientos.recargas' => Equipo::select('departamento_id')->whereHas('recargasTinta'),
            'departamentos.tinta' => self::impresorasConDepartamento()->select('departamento_id')->whereHas('recargasTinta'),
        };
        $opciones = Departamento::whereIn('id', $ids)->orderBy('nombre')->pluck('nombre', 'id')->all();
        if ($this->clave === 'movimientos.salidas' && (clone $ids)->whereNull('departamento_destino_id')->exists()) {
            $opciones[SalidasTable::NO_DESTINATION] = 'Sin destino';
        }

        return $opciones;
    }

    /** @return array<string, string> */
    public function articulos(string $tipo): array
    {
        $opciones = [];
        if ($this->clave === 'movimientos.prestamos') {
            if ($tipo === '' || $tipo === 'equipo') {
                foreach ($this->equipos('prestamos') as $id => $nombre) {
                    $opciones['equipo:'.$id] = $nombre;
                }
            }
            if ($tipo !== 'equipo') {
                $herramientas = Herramienta::whereHas('prestamos');
                if ($tipo !== '') {
                    $herramientas->where('tipo_control', $tipo === 'herramienta_individual' ? 'individual' : 'cantidad');
                }
                foreach ($herramientas->orderBy('nombre')->get(['id', 'nombre', 'codigo_interno']) as $item) {
                    $opciones['herramienta:'.$item->id] = $item->nombre.' · '.($item->codigo_interno ?? '#'.$item->id);
                }
            }

            return $opciones;
        }

        $consulta = app(HistorialMovimientosTable::class)->inventoryEvents()
            ->where('m.tipo', $this->clave === 'movimientos.entradas' ? 'entrada' : 'salida');
        if ($tipo !== '') {
            $consulta->where('d.tipo_item', $tipo);
        }
        $articulos = DB::query()->fromSub($consulta, 'items')
            ->select('tipo_item', 'item_id', 'articulo')->distinct()->orderBy('articulo')->get();
        foreach ($articulos as $item) {
            $opciones[$item->tipo_item.':'.$item->item_id] = MovimientosTable::TYPES[$item->tipo_item].' · '.$item->articulo.' #'.$item->item_id;
        }

        return $opciones;
    }

    /** @return array<int, string> */
    public function prestamosDevueltos(): array
    {
        return (new ConsultaMovimiento($this->clave, []))->query()->reorder()->select('p.id')->distinct()->orderByDesc('p.id')
            ->pluck('p.id')->mapWithKeys(static fn (int $id): array => [$id => 'Préstamo #'.$id])->all();
    }

    /** @return array<int, string> */
    private function equipos(string $relacion): array
    {
        $equipos = $this->clave === 'departamentos.tinta' ? self::impresorasConDepartamento() : Equipo::query();

        return $equipos->whereHas($relacion)->orderBy('numero_inventario')->get(['id', 'numero_inventario', 'numero_serie', 'modelo'])
            ->mapWithKeys(static fn (Equipo $equipo): array => [$equipo->id => $equipo->numero_inventario ?? $equipo->numero_serie ?? ($equipo->modelo.' #'.$equipo->id)])->all();
    }

    /** @return array<int, string> */
    public function impresoras(): array
    {
        return $this->equipos('recargasTinta');
    }

    /** @return Builder<Equipo> */
    public static function impresorasConDepartamento(): Builder
    {
        return Equipo::whereHas('departamento')->whereRelation('tipoEquipo', 'nombre', 'like', '%impresora%');
    }

    /** @return Builder<Tinta> */
    private function tintasUsadas(string $impresora): Builder
    {
        $detalles = RecargaTintaDetalle::select('tinta_id');
        if ($this->clave === 'departamentos.tinta') {
            $detalles->whereHas('recarga', static fn (Builder $q) => $q->whereIn('equipo_id', self::impresorasConDepartamento()->select('id')));
        }
        if ($impresora !== '') {
            $detalles->whereHas('recarga', static fn (Builder $q) => $q->where('equipo_id', (int) $impresora));
        }

        return Tinta::whereIn('id', $detalles);
    }

    /** @return array<int|string, string> */
    public function tintas(string $impresora): array
    {
        return $this->tintasUsadas($impresora)->distinct()->orderBy('nombre')->pluck('nombre', 'nombre')->all();
    }

    /** @return array<int|string, string> */
    public function colores(string $impresora, string $tinta): array
    {
        $consulta = $this->tintasUsadas($impresora);
        if ($tinta !== '') {
            $consulta->where('nombre', $tinta);
        }

        return $consulta->distinct()->orderBy('color')->pluck('color', 'color')->all();
    }

    /** @return array<string, string> */
    public static function tiposHistorial(): array
    {
        return array_intersect_key(HistorialMovimientosTable::TYPES, self::origenesHistorial(auth()->user()));
    }

    /** @return array<string, string> */
    public static function origenesHistorial(User $usuario): array
    {
        $permisos = [
            'apertura' => 'historial.movimientos',
            'entrada' => 'movimientos.entradas', 'salida' => 'movimientos.salidas', 'prestamo' => 'movimientos.prestamos',
            'devolucion' => 'movimientos.devoluciones', 'recarga' => 'inventario.recargas',
        ];
        if ($usuario->can('acceder-taller')) {
            foreach (['ingreso' => 'ingresos', 'servicio' => 'servicio', 'diagnostico' => 'diagnostico', 'pase_salida' => 'pases'] as $tipo => $modulo) {
                $permisos['creacion_'.$tipo] = $permisos['edicion_'.$tipo] = 'taller.'.$modulo;
            }
        }

        return array_filter($permisos, static fn (string $origen): bool => $usuario->can($origen.'.ver'));
    }

    /** @return array<string, string> */
    public function articulosHistorial(): array
    {
        $tipos = self::tiposHistorial();

        return array_filter(HistorialMovimientosTable::ITEMS, static fn (string $clave): bool => ! str_ends_with($clave, '_taller')
            || isset($tipos['creacion_'.str_replace('_taller', '', $clave)]), ARRAY_FILTER_USE_KEY);
    }
}
