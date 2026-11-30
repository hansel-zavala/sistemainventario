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
        $filters = $export->validate($input, IngresosTallerTable::COLUMNS, IngresosTallerTable::filterRules($input));

        return $export->respondWithRows(
            IngresosTallerTable::COLUMNS,
            $filters,
            fn (array $columns): LazyCollection => $table->exportRows($filters, $columns),
            'Ingresos de Taller',
            'ingresos-taller',
            dateLabel: 'Fecha de ingreso',
        );
    }
}
