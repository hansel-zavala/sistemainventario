<?php

namespace App\Http\Controllers;

use App\Models\ServicioTaller;
use App\Services\Compartido\DisenoImpresion;
use App\Services\Taller\EncabezadosEmitidos;
use Illuminate\Contracts\View\View;

class DiagnosticoTallerDocumentoController extends Controller
{
    public function __invoke(ServicioTaller $servicio, EncabezadosEmitidos $encabezados, DisenoImpresion $estilos): View
    {
        $diagnostico = $servicio->diagnostico()->firstOrFail();

        $diseno = $estilos->para();

        return view('livewire.taller.diagnostico.imprimir', compact('diagnostico', 'servicio', 'diseno') + $encabezados->paraImpresion($diagnostico->encabezado_emitido_id));
    }
}
