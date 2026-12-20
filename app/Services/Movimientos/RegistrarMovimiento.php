<?php

namespace App\Services\Movimientos;

use App\Models\Departamento;
use App\Models\Herramienta;
use App\Models\Insumo;
use App\Models\MovimientoInventario;
use App\Models\PrestamoDetalle;
use App\Models\Tinta;
use App\Services\Inventario\CantidadInventario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegistrarMovimiento
{
    private const MAXIMO_BOTELLAS = 4294967295;

    /**
     * @param  array{tipo: 'entrada'|'salida', registrado_por: int, observaciones: ?string, departamento_destino_id?: int, persona_recibe?: string, motivo?: string}  $cabecera
     * @param  array<int, array{tipo_item: string, item_id: int|string, cantidad: int|float|string}>  $detalles
     */
    public function registrar(array $cabecera, array $detalles): void
    {
        $salida = $cabecera['tipo'] === 'salida';
        $grupos = [];
        foreach ($detalles as $indice => $detalle) {
            $tipo = $detalle['tipo_item'];
            $id = (int) $detalle['item_id'];
            if (isset($grupos[$tipo][$id])) {
                throw ValidationException::withMessages([
                    "detalles.$indice.item_id" => 'Este artículo ya fue agregado en esta '.$cabecera['tipo'].'.',
                ]);
            }
            $grupos[$tipo][$id] = $indice;
        }

        DB::transaction(function () use ($cabecera, $detalles, $grupos, $salida): void {
            if ($salida && ! Departamento::query()->whereKey($cabecera['departamento_destino_id'])->where('activo', true)->sharedLock()->first(['id'])) {
                throw ValidationException::withMessages(['departamentoDestinoId' => 'Seleccione un departamento activo.']);
            }

            // Tomar los bloqueos en el mismo orden aunque cambie el orden del formulario.
            $articulos = [];
            foreach (['herramienta' => Herramienta::class, 'insumo' => Insumo::class, 'tinta' => Tinta::class] as $tipo => $modelo) {
                if (isset($grupos[$tipo])) {
                    $articulos[$tipo] = $modelo::query()->whereKey(array_keys($grupos[$tipo]))->where('activo', true)
                        ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                }
            }

            $movimiento = MovimientoInventario::create($cabecera + ['fecha_movimiento' => now()]);
            foreach ($detalles as $indice => $detalle) {
                $tipo = $detalle['tipo_item'];
                $item = $articulos[$tipo][(int) $detalle['item_id']] ?? null;
                if (! $item) {
                    throw ValidationException::withMessages(["detalles.$indice.item_id" => 'El artículo seleccionado no existe o está inactivo.']);
                }
                if ($item instanceof Herramienta && $item->tipo_control === 'individual') {
                    throw ValidationException::withMessages(["detalles.$indice.item_id" => $salida
                        ? 'Las herramientas individuales deben manejarse mediante préstamos.'
                        : 'Las herramientas individuales no reciben entradas por cantidad.']);
                }

                $campo = "detalles.$indice.cantidad";
                $cantidad = CantidadInventario::centesimas($detalle['cantidad']);
                if ($cantidad <= 0 || $cantidad > CantidadInventario::MAXIMO) {
                    throw ValidationException::withMessages([$campo => 'La cantidad está fuera del rango permitido.']);
                }
                if ($cantidad % 100 !== 0) {
                    if ($item instanceof Tinta) {
                        throw ValidationException::withMessages([$campo => 'La tinta se registra en botellas completas.']);
                    }
                    if (! $item->unidadMedida()->sharedLock()->first()?->permite_decimales) {
                        throw ValidationException::withMessages([$campo => 'La unidad de medida de este artículo no permite cantidades decimales.']);
                    }
                }

                if ($item instanceof Tinta) {
                    $disponible = $item->botellas_completas * 100;
                    $anterior = $disponible + (int) round((float) $item->porcentaje_botella_abierta);
                } else {
                    $anterior = CantidadInventario::centesimas($item->cantidad_actual);
                    $disponible = $anterior;
                    if ($salida && $item instanceof Herramienta) {
                        $disponible -= PrestamoDetalle::centesimasPendientesParaActualizar($item->id);
                    }
                }

                if ($salida && $cantidad > $disponible) {
                    throw ValidationException::withMessages([$campo => 'La cantidad solicitada supera la existencia disponible.']);
                }
                $variacion = $salida ? -$cantidad : $cantidad;
                $posterior = $anterior + $variacion;
                if ($posterior > CantidadInventario::MAXIMO || ($item instanceof Tinta && $item->botellas_completas + intdiv($variacion, 100) > self::MAXIMO_BOTELLAS)) {
                    throw ValidationException::withMessages([$campo => 'La cantidad supera la capacidad del inventario.']);
                }

                $item->update($item instanceof Tinta
                    ? ['botellas_completas' => $item->botellas_completas + intdiv($variacion, 100)]
                    : ['cantidad_actual' => CantidadInventario::decimal($posterior)]);
                $movimiento->detalles()->create([
                    'tipo_item' => $tipo,
                    'item_id' => $item->id,
                    'cantidad' => CantidadInventario::decimal($cantidad),
                    'existencia_anterior' => CantidadInventario::decimal($anterior),
                    'existencia_posterior' => CantidadInventario::decimal($posterior),
                ]);
            }
        }, 3);
    }
}
