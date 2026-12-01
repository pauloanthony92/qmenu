<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Invitations;
use App\Http\Controllers\Controller;
use App\Models\Invitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Convites para criar conta: enviar, reenviar e cancelar. */
class InvitationsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Invitations', [
            'validDays' => Invitation::VALID_DAYS,
            'invitations' => Invitation::with('inviter:id,name')->latest()->latest('id')->limit(300)->get()->map(fn (Invitation $i) => [
                'id' => $i->id,
                'email' => $i->email,
                'state' => $i->state(),
                'expires_at' => $i->expires_at->toIso8601String(),
                'accepted_at' => $i->accepted_at?->toIso8601String(),
                'inviter' => $i->inviter?->name,
                'from_request' => (bool) $i->demo_request_id,
                'created_at' => $i->created_at->toIso8601String(),
            ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $inv = Invitations::send($request->user(), (string) $request->input('email'));

        return back()->with('success', "Convite enviado para {$inv->email}.");
    }

    public function resend(Request $request, Invitation $invitation): RedirectResponse
    {
        Invitations::resend($request->user(), $invitation);

        return back()->with('success', "Convite reenviado para {$invitation->email}.");
    }

    public function cancel(Request $request, Invitation $invitation): RedirectResponse
    {
        Invitations::cancel($request->user(), $invitation);

        return back()->with('success', "Convite de {$invitation->email} cancelado.");
    }
}
