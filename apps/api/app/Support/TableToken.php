<?php

namespace App\Support;

use App\Models\Table;

/**
 * Token impresso no QR da mesa: HMAC de restaurante + mesa + versão.
 * Não identifica o cliente; só prova que o pedido vem de um QR válido desta mesa.
 */
class TableToken
{
    public static function for(Table $table): string
    {
        $payload = implode('|', [$table->restaurant_id, $table->id, $table->token_version]);
        $hmac = hash_hmac('sha256', $payload, (string) config('app.key'), true);

        return rtrim(strtr(base64_encode(substr($hmac, 0, 12)), '+/', '-_'), '=');
    }

    public static function valid(Table $table, ?string $token): bool
    {
        return $table->is_active && is_string($token) && hash_equals(self::for($table), $token);
    }
}
