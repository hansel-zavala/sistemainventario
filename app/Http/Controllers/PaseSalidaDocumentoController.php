<?php

namespace App\Http\Controllers;

use App\Models\PaseSalida;
use App\Services\Taller\ConfiguracionTaller;
use Illuminate\Contracts\View\View;

class PaseSalidaDocumentoController extends Controller
{
    public function __invoke(PaseSalida $pase, ConfiguracionTaller $configuracionTaller): View
    {
        return view('livewire.taller.salidas.imprimir', compact('pase') + ['encabezado' => $configuracionTaller->encabezado()]);
    }
}
