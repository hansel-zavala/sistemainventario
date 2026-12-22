<?php

namespace App\Http\Controllers;

use App\Models\Prestamo;
use App\Services\Compartido\DisenoImpresion;
use App\Services\Compartido\EncabezadoExportacion;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PrestamoDocumentoController extends Controller
{
    public function imprimir(Prestamo $prestamo, DisenoImpresion $estilos, EncabezadoExportacion $configuracion): View
    {
        Gate::authorize('movimientos.prestamos.ver');
        abort_unless($prestamo->estado === 'pendiente_firma', 404);
        $prestamo->load(['departamentoDestino', 'usuario', 'detalles.equipo.marca', 'detalles.equipo.tipoEquipo', 'detalles.herramienta.unidadMedida']);

        $diseno = $estilos->para();
        $encabezado = $configuracion->leer();

        return view('livewire.movimientos.prestamos.imprimir', compact('prestamo', 'diseno', 'encabezado'));
    }

    public function descargar(Prestamo $prestamo): StreamedResponse
    {
        Gate::authorize('movimientos.prestamos.ver');
        $ruta = $prestamo->archivo_firmado;
        $disco = Storage::disk('local');
        abort_unless($ruta && $disco->exists($ruta), 404);

        return $disco->download($ruta, 'prestamo-'.$prestamo->id.'-firmado.'.pathinfo($ruta, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
