<?php

namespace App\Http\Controllers;

use App\Models\ServicioTaller;
use App\Services\Taller\EncabezadosEmitidos;
use Illuminate\Contracts\View\View;

class DiagnosticoTallerDocumentoController extends Controller
{
    public function __invoke(ServicioTaller $servicio, EncabezadosEmitidos $encabezados): View
    {
        $diagnostico = $servicio->diagnostico()->firstOrFail();

        return view('livewire.taller.diagnostico.imprimir', compact('diagnostico', 'servicio') + $encabezados->paraImpresion($diagnostico->encabezado_emitido_id));
    }
}
