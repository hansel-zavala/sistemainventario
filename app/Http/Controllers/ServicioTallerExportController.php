<?php

namespace App\Http\Controllers;

use App\Services\Compartido\TableExport;
use App\Services\Taller\ConfiguracionTaller;
use App\Services\Taller\Servicio\ServiciosTallerTable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\LazyCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServicioTallerExportController extends Controller
{
    public function __invoke(Request $request, ServiciosTallerTable $table, TableExport $export, ConfiguracionTaller $configuracionTaller): View|StreamedResponse
    {
        $input = $request->query();
        $filters = $export->validate($input, ServiciosTallerTable::COLUMNS, ServiciosTallerTable::filterRules($input));

        return $export->respondWithRows(
            ServiciosTallerTable::COLUMNS,
            $filters,
            fn (array $columns): LazyCollection => $table->exportRows($filters, $columns),
            'Hojas de servicio',
            'servicios-taller',
            dateLabel: 'Fecha de entrega',
            encabezado: $configuracionTaller->encabezado(),
        );
    }
}
