<?php

namespace App\Http\Controllers;

use App\Services\PasesSalidaTable;
use App\Services\TableExport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\LazyCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PasesSalidaExportController extends Controller
{
    public function __invoke(Request $request, PasesSalidaTable $table, TableExport $export): View|StreamedResponse
    {
        $input = $request->query();
        $filters = $export->validate($input, PasesSalidaTable::COLUMNS, PasesSalidaTable::filterRules($input));

        return $export->respondWithRows(
            PasesSalidaTable::COLUMNS,
            $filters,
            fn (array $columns): LazyCollection => $table->exportRows($filters, $columns),
            'Pases de salida',
            'pases-de-salida',
            dateLabel: 'Fecha de entrega',
        );
    }
}
