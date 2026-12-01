<?php

namespace App\Support;

use App\Models\Restaurant;

/**
 * Token da pré-visualização: abre o site de um restaurante ainda por publicar
 * (só leitura, sem pedidos). HMAC de id + slug: muda se o endereço mudar.
 */
class PreviewToken
{
    public static function for(Restaurant $restaurant): string
    {
        $hmac = hash_hmac('sha256', 'preview|'.$restaurant->id.'|'.$restaurant->slug, (string) config('app.key'), true);

        return rtrim(strtr(base64_encode(substr($hmac, 0, 16)), '+/', '-_'), '=');
    }

    public static function valid(Restaurant $restaurant, ?string $token): bool
    {
        return is_string($token) && $token !== '' && hash_equals(self::for($restaurant), $token);
    }
}
