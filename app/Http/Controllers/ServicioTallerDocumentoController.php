<?php

namespace App\Http\Controllers;

use App\Models\ServicioTaller;
use App\Services\Compartido\EncabezadoExportacion;
use Illuminate\Contracts\View\View;

class ServicioTallerDocumentoController extends Controller
{
    public function __invoke(ServicioTaller $servicio, EncabezadoExportacion $configuracion): View
    {
        return view('livewire.taller.servicio.imprimir', compact('servicio') + ['encabezado' => $configuracion->leer()]);
    }
}
