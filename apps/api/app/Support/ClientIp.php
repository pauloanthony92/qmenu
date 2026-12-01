<?php

namespace App\Support;

use Illuminate\Http\Request;

/** IP do cliente final. O cabeçalho do Astro só é aceite quando vem com o segredo interno. */
class ClientIp
{
    public static function from(Request $request): ?string
    {
        $secret = (string) config('qmenu.internal_secret');
        $fromWeb = $secret !== '' && hash_equals($secret, (string) $request->header('X-QMenu-Internal'));

        return $fromWeb && $request->header('X-QMenu-Client-IP') ? (string) $request->header('X-QMenu-Client-IP') : $request->ip();
    }
}
