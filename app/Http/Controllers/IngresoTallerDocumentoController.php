<?php

namespace App\Http\Controllers;

use App\Models\IngresoTaller;
use App\Services\Compartido\DisenoImpresion;
use App\Services\Taller\EncabezadosEmitidos;
use App\Services\Taller\Ingresos\RegistrarIngresoTaller;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IngresoTallerDocumentoController extends Controller
{
    public function imprimir(IngresoTaller $ingreso, EncabezadosEmitidos $encabezados, DisenoImpresion $estilos): View
    {
        abort_unless($ingreso->emitido(), 404);

        $diseno = $estilos->para();

        return view('livewire.taller.ingresos.imprimir', compact('ingreso', 'diseno') + $encabezados->paraImpresion($ingreso->encabezado_emitido_id));
    }

    public function descargar(IngresoTaller $ingreso): StreamedResponse
    {
        abort_unless($ingreso->firmado() && $ingreso->archivo_firmado, 404);

        $disco = Storage::disk(RegistrarIngresoTaller::DISCO_FIRMAS);
        abort_unless($disco->exists($ingreso->archivo_firmado), 404);

        $extension = pathinfo($ingreso->archivo_firmado, PATHINFO_EXTENSION);

        return $disco->download($ingreso->archivo_firmado, $ingreso->folio.'-firmado.'.$extension, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
