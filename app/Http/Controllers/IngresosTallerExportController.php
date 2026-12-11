<?php

namespace App\Http\Controllers;

use App\Services\IngresosTallerTable;
use App\Services\TableExport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\LazyCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IngresosTallerExportController extends Controller
{
    public function __invoke(Request $request, IngresosTallerTable $table, TableExport $export): View|StreamedResponse
    {
        $input = $request->query();
        $enAtencion = $request->routeIs('taller.atencion.exportar');
        $columns = IngresosTallerTable::columns($enAtencion);
        $filters = $export->validate($input, $columns, IngresosTallerTable::filterRules($input, $enAtencion));

        return $export->respondWithRows(
            $columns,
            $filters,
            fn (array $selected): LazyCollection => $table->exportRows($filters, $selected, $enAtencion),
            $enAtencion ? 'Atención de Taller' : 'Ingresos de Taller',
            $enAtencion ? 'atencion-taller' : 'ingresos-taller',
            dateLabel: 'Fecha de ingreso',
        );
    }
}
