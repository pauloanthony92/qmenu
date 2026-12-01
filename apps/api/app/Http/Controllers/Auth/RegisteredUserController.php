<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Registo, passo 1: a conta. Só abre com um convite válido enviado pela QMenu. */
class RegisteredUserController extends Controller
{
    public function create(Request $request): Response
    {
        $token = $request->query('convite');
        $invitation = Invitation::findValidByToken(is_string($token) ? $token : null);

        if (! $invitation) {
            return Inertia::render('auth/InviteOnly', [
                'publicUrl' => config('qmenu.public_url'),
                'reason' => $token ? 'Este convite já não é válido. Peça um novo à QMenu.' : null,
            ]);
        }

        return Inertia::render('auth/Register', [
            'invitation' => ['email' => $invitation->email, 'token' => $token],
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'convite' => ['required', 'string'],
            'name' => 'required|string|max:255',
            // Uma só vez: o formulário tem "mostrar palavra-passe" em vez de pedir para repetir.
            'password' => ['required', 'string', 'min:8'],
        ], [
            'convite.required' => 'Precisa de um convite para criar conta.',
            'name.required' => 'Indique o seu nome.',
            'password.required' => 'Escolha uma palavra-passe.',
            'password.min' => 'A palavra-passe tem de ter pelo menos 8 caracteres.',
        ]);

        $user = DB::transaction(function () use ($request) {
            $invitation = Invitation::where('token_hash', Invitation::hashToken($request->string('convite')))->lockForUpdate()->first();
            if (! $invitation?->isPending()) {
                throw ValidationException::withMessages(['convite' => 'Este convite já não é válido. Peça um novo à QMenu.']);
            }
            // O email é sempre o do convite, venha o que vier no formulário.
            if (User::where('email', $invitation->email)->exists()) {
                throw ValidationException::withMessages(['convite' => 'Já existe uma conta com este email. Entre ou recupere a palavra-passe.']);
            }

            $user = User::create([
                'name' => $request->name,
                'email' => $invitation->email,
                'password' => Hash::make($request->password),
            ]);
            $invitation->update(['accepted_at' => now(), 'user_id' => $user->id]);

            return $user;
        });

        event(new Registered($user));

        Auth::login($user);

        return redirect('/registo/restaurante'); // passo 2 de 3: o restaurante
    }
}
