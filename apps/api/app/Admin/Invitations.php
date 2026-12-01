<?php

namespace App\Admin;

use App\Mail\InvitationMail;
use App\Models\DemoRequest;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Enviar, reenviar e cancelar convites. Um email tem no máximo um convite pendente. */
class Invitations
{
    public static function send(?User $admin, string $email, ?DemoRequest $from = null): Invitation
    {
        $email = mb_strtolower(trim($email));
        Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']], [
            'email.required' => 'Indique o email da pessoa.',
            'email.email' => 'Indique um email válido.',
        ])->validate();
        if (User::where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'Esta pessoa já tem conta na QMenu.']);
        }

        $token = Str::random(48);
        $invitation = DB::transaction(function () use ($admin, $email, $from, $token) {
            Invitation::where('email', $email)->whereNull('accepted_at')->whereNull('cancelled_at')->update(['cancelled_at' => now()]);
            $inv = Invitation::create([
                'email' => $email,
                'token_hash' => Invitation::hashToken($token),
                'expires_at' => now()->addDays(Invitation::VALID_DAYS),
                'invited_by' => $admin?->id,
                'demo_request_id' => $from?->id,
            ]);
            $from?->update(['status' => 'convidado']);
            if ($admin) {
                AdminLog::record($admin, 'invite.send', data: ['email' => $email]);
            }

            return $inv;
        });

        Mail::to($email)->queue(new InvitationMail(self::link($token)));

        return $invitation->setAttribute('plain_token', $token);
    }

    public static function resend(User $admin, Invitation $inv): Invitation
    {
        if ($inv->accepted_at) {
            throw ValidationException::withMessages(['action' => 'Este convite já foi usado.']);
        }
        if (User::where('email', $inv->email)->exists()) {
            throw ValidationException::withMessages(['action' => 'Esta pessoa já tem conta na QMenu.']);
        }
        $token = Str::random(48);
        DB::transaction(function () use ($admin, $inv, $token) {
            // Um só link válido por email: os outros convites pendentes deixam de funcionar.
            Invitation::where('email', $inv->email)->whereKeyNot($inv->id)->whereNull('accepted_at')->whereNull('cancelled_at')->update(['cancelled_at' => now()]);
            $inv->update(['token_hash' => Invitation::hashToken($token), 'expires_at' => now()->addDays(Invitation::VALID_DAYS), 'cancelled_at' => null]);
            AdminLog::record($admin, 'invite.resend', data: ['email' => $inv->email]);
        });
        Mail::to($inv->email)->queue(new InvitationMail(self::link($token)));

        return $inv->setAttribute('plain_token', $token);
    }

    public static function cancel(User $admin, Invitation $inv): void
    {
        if ($inv->accepted_at) {
            throw ValidationException::withMessages(['action' => 'Este convite já foi usado.']);
        }
        DB::transaction(function () use ($admin, $inv) {
            $inv->update(['cancelled_at' => now()]);
            AdminLog::record($admin, 'invite.cancel', data: ['email' => $inv->email]);
        });
    }

    public static function link(string $token): string
    {
        return url('/register?convite='.$token);
    }
}
