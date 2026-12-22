<?php

namespace App\Http\Controllers;

use App\Models\ServicioTaller;
use App\Services\Compartido\DisenoImpresion;
use App\Services\Taller\EncabezadosEmitidos;
use Illuminate\Contracts\View\View;

class ServicioTallerDocumentoController extends Controller
{
    public function __invoke(ServicioTaller $servicio, EncabezadosEmitidos $encabezados, DisenoImpresion $estilos): View
    {
        $diseno = $estilos->para();

        return view('livewire.taller.servicio.imprimir', compact('servicio', 'diseno') + $encabezados->paraImpresion($servicio->encabezado_emitido_id));
    }
}
