<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Controla que la cuenta esté activa y que siga teniendo acceso a la escuela
 * en la que está trabajando. Si la dieron de baja en esa escuela pero tiene
 * otra, la pasa a la otra; si no le queda ninguna, cierra la sesión.
 */
class UsuarioActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->esSuperadmin()) {
            $ok = $user->activo && ($user->accesoVigente() || $this->pasarAOtra($user));
            if (! $ok) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with('status', 'Tu cuenta no está activa en ninguna escuela.');
            }
        }

        return $next($request);
    }

    private function pasarAOtra($user): bool
    {
        $otra = $user->escuelasDisponibles()->first();

        return $otra && $user->cambiarEscuela($otra->id);
    }
}
