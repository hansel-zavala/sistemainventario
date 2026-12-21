<?php

namespace App\Http\Controllers;

use App\Services\Compartido\TableExport;
use App\Services\Taller\ConfiguracionTaller;
use App\Services\Taller\Ingresos\IngresosTallerTable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\LazyCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IngresosTallerExportController extends Controller
{
    public function __invoke(Request $request, IngresosTallerTable $table, TableExport $export, ConfiguracionTaller $configuracionTaller): View|StreamedResponse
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
            encabezado: $configuracionTaller->encabezado(),
        );
    }
}
