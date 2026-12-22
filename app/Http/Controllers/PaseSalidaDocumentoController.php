<?php

namespace App\Http\Controllers;

use App\Models\PaseSalida;
use App\Services\Compartido\DisenoImpresion;
use App\Services\Taller\EncabezadosEmitidos;
use Illuminate\Contracts\View\View;

class PaseSalidaDocumentoController extends Controller
{
    public function __invoke(PaseSalida $pase, EncabezadosEmitidos $encabezados, DisenoImpresion $estilos): View
    {
        $diseno = $estilos->para();

        return view('livewire.taller.salidas.imprimir', compact('pase', 'diseno') + $encabezados->paraImpresion($pase->encabezado_emitido_id));
    }
}
