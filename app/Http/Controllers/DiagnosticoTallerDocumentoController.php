<?php

namespace App\Http\Controllers;

use App\Models\ServicioTaller;
use App\Services\Taller\ConfiguracionTaller;
use Illuminate\Contracts\View\View;

class DiagnosticoTallerDocumentoController extends Controller
{
    public function __invoke(ServicioTaller $servicio, ConfiguracionTaller $configuracionTaller): View
    {
        $diagnostico = $servicio->diagnostico()->firstOrFail();

        return view('livewire.taller.diagnostico.imprimir', compact('diagnostico', 'servicio') + ['encabezado' => $configuracionTaller->encabezado()]);
    }
}
