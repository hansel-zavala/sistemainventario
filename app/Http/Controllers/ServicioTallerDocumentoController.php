<?php

namespace App\Http\Controllers;

use App\Models\ServicioTaller;
use App\Services\Taller\ConfiguracionTaller;
use Illuminate\Contracts\View\View;

class ServicioTallerDocumentoController extends Controller
{
    public function __invoke(ServicioTaller $servicio, ConfiguracionTaller $configuracionTaller): View
    {
        return view('livewire.taller.servicio.imprimir', compact('servicio') + ['encabezado' => $configuracionTaller->encabezado()]);
    }
}
