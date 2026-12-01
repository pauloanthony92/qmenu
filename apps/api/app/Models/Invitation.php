<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Convite para criar conta na QMenu. O token só existe em claro no email; aqui guarda-se o sha256. */
class Invitation extends Model
{
    public const VALID_DAYS = 14;

    protected $fillable = ['email', 'token_hash', 'expires_at', 'accepted_at', 'cancelled_at', 'invited_by', 'demo_request_id', 'user_id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'accepted_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Convite ainda utilizável para este token (nem usado, nem cancelado, nem expirado). */
    public static function findValidByToken(?string $token): ?self
    {
        if (! is_string($token) || $token === '') {
            return null;
        }
        $inv = self::where('token_hash', self::hashToken($token))->first();

        return $inv?->isPending() ? $inv : null;
    }

    public function isPending(): bool
    {
        return ! $this->accepted_at && ! $this->cancelled_at && $this->expires_at->isFuture();
    }

    /** pendente | aceite | expirado | cancelado */
    public function state(): string
    {
        return match (true) {
            (bool) $this->accepted_at => 'aceite',
            (bool) $this->cancelled_at => 'cancelado',
            $this->expires_at->isPast() => 'expirado',
            default => 'pendente',
        };
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function demoRequest(): BelongsTo
    {
        return $this->belongsTo(DemoRequest::class);
    }
}
