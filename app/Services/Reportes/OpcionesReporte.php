<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class OpcionesReporte
{
    /** @return array<string,string> */
    public static function grupos(Reporte $reporte): array
    {
        return array_intersect_key($reporte->columnas, array_flip([
            'disponibilidad', 'estado', 'tipo', 'tipo_item', 'modulo', 'accion', 'rol', 'activo', 'etapa', 'documento',
            'categoria', 'departamento', 'destino', 'tecnico', 'color', 'unidad', 'control', 'marca', 'responsable',
        ]));
    }

    /** @return array<string,string> */
    public static function obligatorias(Reporte $reporte): array
    {
        return array_slice($reporte->columnas, 0, 1, true) + array_intersect_key($reporte->columnas, array_flip([
            'codigo', 'nombre', 'id', 'fecha', 'articulo', 'prestamo', 'servicio', 'diagnostico', 'folio', 'inventario', 'referencia',
            'entrada', 'salida', 'recarga', 'registro', 'name', 'unidad', 'departamento', 'destino', 'tipo', 'tecnico', 'tinta', 'impresora', 'accion',
        ]));
    }

    /** @param array<string,mixed> $entrada
     * @return array<string,mixed>
     */
    public static function validar(Reporte $reporte, array $entrada): array
    {
        $grupos = self::grupos($reporte);
        $reglas = ['opciones' => ['array:resumen,grafico,detalle,firmas,orientacion,columnas,grupo,orden'],
            'opciones.orientacion' => ['in:auto,vertical,horizontal'], 'opciones.orden' => ['in:mayor,menor,nombre'],
            'opciones.grupo' => ['nullable', 'string', Rule::in(array_keys($grupos))],
            'opciones.columnas' => ['array', 'list'], 'opciones.columnas.*' => ['string', Rule::in(array_keys($reporte->columnas))]];
        foreach (['resumen', 'grafico', 'detalle', 'firmas'] as $campo) {
            $reglas['opciones.'.$campo] = ['boolean'];
        }
        $validador = Validator::make(['opciones' => $entrada], $reglas);
        abort_if($validador->fails(), 422, 'Opciones de reporte inválidas.');
        $resumen = (bool) ($entrada['resumen'] ?? false) && $grupos !== [];
        $detalle = (bool) ($entrada['detalle'] ?? true);
        abort_unless($detalle || $resumen, 422, 'Incluye el resumen o el detalle.');
        $columnas = self::obligatorias($reporte) + array_flip($entrada['columnas'] ?? array_keys($reporte->columnas));

        return ['resumen' => $resumen, 'grafico' => $resumen && (bool) ($entrada['grafico'] ?? false), 'detalle' => $detalle,
            'firmas' => (bool) ($entrada['firmas'] ?? false), 'orientacion' => $entrada['orientacion'] ?? 'auto',
            'grupo' => ($entrada['grupo'] ?? null) ?: array_key_first($grupos), 'orden' => $entrada['orden'] ?? 'mayor',
            'columnas' => array_intersect_key($reporte->columnas, $columnas)];
    }

    /** @param iterable<array<string,mixed>> $filas
     * @param  array<string,mixed>  $opciones
     * @return array<string,int>
     */
    public static function resumen(iterable $filas, array $opciones): array
    {
        $grupos = [];
        foreach ($filas as $fila) {
            $grupo = $fila[$opciones['grupo']] ?? 'Sin registrar';
            $grupos[$grupo] = ($grupos[$grupo] ?? 0) + 1;
        }
        match ($opciones['orden']) {
            'nombre' => ksort($grupos, SORT_NATURAL | SORT_FLAG_CASE),
            'menor' => asort($grupos),
            default => arsort($grupos),
        };

        return $grupos;
    }
}
