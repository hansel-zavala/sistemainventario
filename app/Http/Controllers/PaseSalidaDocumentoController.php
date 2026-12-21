<?php

namespace App\Http\Controllers;

use App\Models\PaseSalida;
use App\Services\Taller\EncabezadosEmitidos;
use Illuminate\Contracts\View\View;

class PaseSalidaDocumentoController extends Controller
{
    public function __invoke(PaseSalida $pase, EncabezadosEmitidos $encabezados): View
    {
        return view('livewire.taller.salidas.imprimir', compact('pase') + $encabezados->paraImpresion($pase->encabezado_emitido_id));
    }
}
