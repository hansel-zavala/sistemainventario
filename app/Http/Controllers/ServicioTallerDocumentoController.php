<?php

namespace App\Http\Controllers;

use App\Models\ServicioTaller;
use Illuminate\Contracts\View\View;

class ServicioTallerDocumentoController extends Controller
{
    public function __invoke(ServicioTaller $servicio): View
    {
        return view('livewire.taller.servicio.imprimir', compact('servicio'));
    }
}
