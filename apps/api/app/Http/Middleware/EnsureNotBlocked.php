<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Uma pessoa bloqueada pela QMenu perde a sessão no pedido seguinte. */
class EnsureNotBlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->isBlocked()) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return $request->expectsJson()
                ? response()->json(['message' => 'Esta conta está bloqueada. Contacte a QMenu.'], 403)
                : redirect('/login')->withErrors(['email' => 'Esta conta está bloqueada. Contacte a QMenu.']);
        }

        return $next($request);
    }
}
