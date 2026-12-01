<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Área /admin: só super admins, e só depois do código do telemóvel nesta sessão.
 * Para qualquer outra pessoa responde 404 (não revela que existe).
 */
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next, string $stage = 'full'): Response
    {
        $user = $request->user();
        abort_unless($user && $user->is_super_admin, 404);

        // Segundo fator desligado por decisão do dono da QMenu (QMENU_ADMIN_2FA=false): basta ser super admin.
        if ($stage === 'full' && config('qmenu.admin_two_factor')) {
            if (! $user->two_factor_confirmed_at) {
                abort_if(! $request->isMethod('GET'), 404);

                return redirect('/admin/2fa/configurar');
            }
            if (! $request->session()->get('admin_2fa_at') || $request->session()->get('admin_2fa_user') !== $user->id) {
                abort_if(! $request->isMethod('GET'), 404);

                return redirect('/admin/2fa');
            }
        }

        return $next($request);
    }
}
