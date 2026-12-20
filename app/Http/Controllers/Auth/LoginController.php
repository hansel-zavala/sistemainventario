<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Administracion\Auditorias\RegistrarAuditoria;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Ingresa tu correo electrónico.',
            'email.string' => 'Ingresa un correo electrónico válido.',
            'email.email' => 'Ingresa un correo electrónico válido.',
            'email.max' => 'El correo electrónico no puede superar los 255 caracteres.',
            'password.required' => 'Ingresa tu contraseña.',
            'password.string' => 'Ingresa una contraseña válida.',
        ]);

        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');
        $guard->setRememberDuration(480);
        $usuarioIntentado = User::query()->where('email', $credentials['email'])->first();

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RegistrarAuditoria::eventoAutenticacion(
                'inicio_sesion_fallido',
                $usuarioIntentado,
                $request,
                ['resultado' => 'credenciales_invalidas'],
            );

            return back()
                ->withErrors([
                    'email' => 'Las credenciales ingresadas no son correctas.',
                ])
                ->onlyInput('email', 'remember');
        }

        $request->session()->regenerate();

        if (! Auth::user()->activo) {
            RegistrarAuditoria::eventoAutenticacion(
                'inicio_sesion_fallido',
                Auth::user(),
                $request,
                ['resultado' => 'cuenta_inactiva'],
            );
            Auth::logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withErrors([
                    'email' => 'Este usuario se encuentra inactivo.',
                ]);
        }

        $window = [
            'user_id' => Auth::id(),
            'expires_at' => now()->addHours(8)->timestamp,
            'password' => hash('sha256', Auth::user()->getAuthPassword()),
        ];
        $request->session()->put('auth_window', $window);

        RegistrarAuditoria::eventoAutenticacion(
            'inicio_sesion_exitoso',
            Auth::user(),
            $request,
            ['recordarme' => $request->boolean('remember')],
            Auth::id(),
        );

        if ($request->boolean('remember')) {
            Cookie::queue(Cookie::make('auth_workday', json_encode($window), 480));
        } else {
            Cookie::queue(Cookie::forget('auth_workday'));
            Cookie::queue(Cookie::forget($guard->getRecallerName()));
        }

        return redirect()->intended(route(Auth::user()->rutaInicio()))->with('toast', [
            'type' => 'success',
            'title' => 'Inicio de sesión',
            'message' => 'Iniciaste sesión correctamente.',
        ]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        if ($request->user() instanceof User) {
            RegistrarAuditoria::eventoAutenticacion(
                'cierre_sesion',
                $request->user(),
                $request,
                usuarioResponsableId: $request->user()->getKey(),
            );
        }

        Auth::logout();

        Cookie::queue(Cookie::forget('auth_workday'));

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Cerraste sesión correctamente.');
    }
}
