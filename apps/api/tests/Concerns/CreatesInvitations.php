<?php

namespace Tests\Concerns;

use App\Models\Invitation;
use Illuminate\Support\Str;

/** Convites válidos para testes que criam contas (o registo só abre com convite). */
trait CreatesInvitations
{
    protected function inviteToken(string $email): string
    {
        $token = Str::random(48);
        Invitation::create([
            'email' => mb_strtolower($email),
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(14),
        ]);

        return $token;
    }
}
