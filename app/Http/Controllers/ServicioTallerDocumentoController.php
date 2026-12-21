<?php

namespace App\Http\Controllers;

use App\Models\ServicioTaller;
use App\Services\Taller\EncabezadosEmitidos;
use Illuminate\Contracts\View\View;

class ServicioTallerDocumentoController extends Controller
{
    public function __invoke(ServicioTaller $servicio, EncabezadosEmitidos $encabezados): View
    {
        return view('livewire.taller.servicio.imprimir', compact('servicio') + $encabezados->paraImpresion($servicio->encabezado_emitido_id));
    }
}
