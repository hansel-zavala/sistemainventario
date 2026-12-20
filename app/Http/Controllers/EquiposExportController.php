<?php

namespace App\Http\Controllers;

use App\Services\Compartido\EncabezadoExportacion;
use App\Services\Compartido\TableExport;
use App\Services\Inventario\EquiposTecnologicos\EquiposTable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EquiposExportController extends Controller
{
    public function __invoke(Request $request, EquiposTable $table, TableExport $export, EncabezadoExportacion $encabezado): View|StreamedResponse
    {
        abort_unless($request->user()?->activo, 403);
        $filters = $table->validate($request->query());

        return $export->response(
            $table->query($filters), EquiposTable::COLUMNS, $filters,
            EquiposTable::row(...), 'Equipos tecnológicos', 'equipos', 'No se encontraron equipos con estos filtros.',
            encabezado: $encabezado->leer(),
        );
    }
}
