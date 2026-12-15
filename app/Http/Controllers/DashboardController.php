<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Dashboard\ExistenciasBajas;
use App\Services\Dashboard\Indicadores;
use App\Services\Dashboard\RegistroWidgets;
use App\Services\Dashboard\Seguimiento;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class DashboardController extends Controller
{
    public function __invoke(Request $request, RegistroWidgets $registro, Indicadores $indicadores, Seguimiento $seguimiento, ExistenciasBajas $existencias): View
    {
        $usuario = $request->user();
        $panel = $registro->para($usuario);
        $widgets = $panel['widgets'];
        $ahora = now()->locale('es');
        $saludo = match (true) {
            $ahora->hour < 6, $ahora->hour >= 18 => 'Buenas noches',
            $ahora->hour < 12 => 'Buenos días',
            default => 'Buenas tardes',
        };

        $bajas = $existencias->consultar($widgets);
        $datos = $indicadores->consultar($widgets, $bajas);

        return view('dashboard', [
            'widgets' => $widgets,
            'secciones' => $panel['secciones'],
            'historicos' => $panel['historicos'],
            'actuales' => $panel['actuales'],
            'titulo' => $saludo.', '.Str::before(Str::squish($usuario->name), ' '),
            'fecha' => Str::ucfirst($ahora->isoFormat('dddd, D [de] MMMM [de] YYYY')),
            'hoy' => $ahora->toDateString(),
            'actualizado' => $ahora->format('H:i:s'),
            'datos' => $datos,
            'alertas' => isset($widgets['alertas']) ? $seguimiento->alertas($widgets['alertas']['fuentes'], $datos, $bajas) : null,
            'administracion' => isset($widgets['administracion']) ? $seguimiento->administracion($widgets['administracion']['fuentes']) : null,
            'puedeVerBajas' => $usuario->can(['reportes.ver', 'reportes.inventario']),
        ]);
    }
}
