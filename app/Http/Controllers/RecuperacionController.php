<?php

namespace App\Http\Controllers;

use App\Services\Administracion\Respaldos\GestionRespaldos;
use App\Services\Administracion\Respaldos\RecuperacionInventario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class RecuperacionController extends Controller
{
    public function analizar(Request $request, RecuperacionInventario $recuperacion): RedirectResponse
    {
        abort_unless($request->user()->esSuperadministradorActivo(), 403);
        $request->validate(['archivo' => 'required|file|max:262144'], [
            'archivo.*' => 'Selecciona un respaldo .sql.enc de hasta 256 MB.',
        ]);
        $archivo = $request->file('archivo');
        if (! str_ends_with($archivo->getClientOriginalName(), '.sql.enc') || strlen($archivo->getClientOriginalName()) > 255) {
            throw ValidationException::withMessages(['archivo' => 'Selecciona el archivo original con extensión .sql.enc.']);
        }
        $token = $recuperacion->subir($archivo, $request->user());
        $request->session()->put('recuperacion', $token);

        return to_route('administracion.configuracion.respaldos');
    }

    public function restaurar(Request $request, RecuperacionInventario $recuperacion): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->esSuperadministradorActivo(), 403);
        $request->validate([
            'confirmacion' => ['required', 'in:RESTAURAR'],
            'password' => ['required', 'string', 'max:1024'],
            'analisis' => ['required', 'integer'],
        ], ['confirmacion.*' => 'Escribe RESTAURAR para confirmar.', 'password.*' => 'Introduce tu contraseña actual.']);
        $token = $request->session()->get('recuperacion');
        $vista = $recuperacion->vista($token, $actor);
        if (! $vista || $vista['id'] !== $request->integer('analisis')) {
            throw ValidationException::withMessages(['recuperacion' => 'La vista previa cambió o caducó. Vuelve a comprobar el archivo.']);
        }
        if (! Hash::check($request->input('password'), $actor->getAuthPassword())) {
            app(GestionRespaldos::class)->auditar('recuperacion_denegada', $vista['id']);
            throw ValidationException::withMessages(['password' => 'Contraseña incorrecta.']);
        }
        $recuperacion->confirmar($token, $actor);
        $request->session()->forget('recuperacion');

        return to_route('administracion.configuracion.respaldos')->with('restauracion', true);
    }
}
