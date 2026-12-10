<?php

namespace App\Http\Controllers;

use App\Models\PaseSalida;
use Illuminate\Contracts\View\View;

class PaseSalidaDocumentoController extends Controller
{
    public function __invoke(PaseSalida $pase): View
    {
        return view('livewire.taller.salidas.imprimir', compact('pase'));
    }
}
