<?php

namespace App\Http\Controllers;

use App\Models\PaseSalida;
use App\Services\Compartido\EncabezadoExportacion;
use Illuminate\Contracts\View\View;

class PaseSalidaDocumentoController extends Controller
{
    public function __invoke(PaseSalida $pase, EncabezadoExportacion $configuracion): View
    {
        return view('livewire.taller.salidas.imprimir', compact('pase') + ['encabezado' => $configuracion->leer()]);
    }
}
