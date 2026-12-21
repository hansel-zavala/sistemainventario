<?php

namespace App\Http\Controllers;

use App\Services\Compartido\TableExport;
use App\Services\Taller\ConfiguracionTaller;
use App\Services\Taller\Diagnostico\DiagnosticosTallerTable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\LazyCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DiagnosticosTallerExportController extends Controller
{
    public function __invoke(Request $request, DiagnosticosTallerTable $table, TableExport $export, ConfiguracionTaller $configuracionTaller): View|StreamedResponse
    {
        $input = $request->query();
        $filters = $export->validate($input, DiagnosticosTallerTable::COLUMNS, DiagnosticosTallerTable::filterRules($input));

        return $export->respondWithRows(
            DiagnosticosTallerTable::COLUMNS,
            $filters,
            fn (array $columns): LazyCollection => $table->exportRows($filters, $columns),
            'Diagnósticos de Taller',
            'diagnosticos-taller',
            dateLabel: 'Fecha de entrega',
            encabezado: $configuracionTaller->encabezado(),
        );
    }
}
