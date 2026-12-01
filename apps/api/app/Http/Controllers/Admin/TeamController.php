<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminLog;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Equipa QMenu: quem tem acesso ao admin. Dar e retirar o acesso sem comandos no servidor. */
class TeamController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/Team', [
            'admins' => User::where('is_super_admin', true)->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'is_me' => $u->is($request->user()),
                'blocked' => $u->isBlocked(),
            ])->values(),
        ]);
    }

    public function grant(Request $request): RedirectResponse
    {
        $email = mb_strtolower(trim((string) $request->validate(['email' => ['required', 'email', 'max:255']], [
            'email.required' => 'Indique o email da pessoa.',
            'email.email' => 'Indique um email válido.',
        ])['email']));

        $user = User::where('email', $email)->first();
        if (! $user) {
            throw ValidationException::withMessages(['email' => 'Não existe nenhuma conta com este email. A pessoa tem de criar conta primeiro.']);
        }
        if ($user->is_super_admin) {
            throw ValidationException::withMessages(['email' => 'Esta pessoa já tem acesso ao admin.']);
        }

        DB::transaction(function () use ($request, $user) {
            $user->forceFill(['is_super_admin' => true])->save();
            AdminLog::record($request->user(), 'admin.grant', user: $user);
        });

        return back()->with('success', "{$user->email} tem agora acesso ao admin.");
    }

    public function revoke(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['action' => 'Não pode retirar o seu próprio acesso.']);
        }

        DB::transaction(function () use ($request, $user) {
            // Nunca ficar sem nenhum super admin.
            // Bloqueia as linhas e conta em PHP: o PostgreSQL não aceita FOR UPDATE com count().
            if (User::where('is_super_admin', true)->lockForUpdate()->pluck('id')->count() <= 1) {
                throw ValidationException::withMessages(['action' => 'Tem de ficar pelo menos uma pessoa com acesso ao admin.']);
            }
            $user->forceFill(['is_super_admin' => false])->save();
            AdminLog::record($request->user(), 'admin.revoke', user: $user);
        });

        return back()->with('success', "{$user->email} deixou de ter acesso ao admin.");
    }
}
