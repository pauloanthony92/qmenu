<?php

namespace App\Support;

use App\Models\Restaurant;
use Illuminate\Support\Str;

/** Endereço do restaurante na QMenu: <slug>.qmenu.pt */
class Subdomain
{
    public const RESERVED = ['www', 'api', 'painel', 'admin', 'app', 'mail', 'demo', 'qmenu', 'static', 'cdn', 'status', 'ajuda', 'blog'];

    /** null se o endereço serve; senão, o motivo para mostrar ao dono. */
    public static function problem(string $slug, ?int $ignoreId = null): ?string
    {
        if (! preg_match('/^[a-z0-9][a-z0-9-]{1,28}[a-z0-9]$/', $slug)) {
            return 'Use só letras, números e hífens (3 a 30).';
        }
        if (in_array($slug, self::RESERVED, true)) {
            return 'Este endereço está reservado.';
        }
        if (Restaurant::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            return 'Este endereço já está ocupado.';
        }

        return null;
    }

    public static function suggest(string $name): string
    {
        return trim(Str::limit(Str::slug(Str::ascii($name)), 30, ''), '-');
    }
}
