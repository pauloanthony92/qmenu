<?php

namespace App\Support;

use InvalidArgumentException;

/** Normaliza as redes sociais (guarda-se só o nome de utilizador) e valida o link do Google Maps. */
class SocialLinks
{
    private const HOSTS = [
        'instagram' => ['instagram.com'],
        'facebook' => ['facebook.com', 'fb.com', 'm.facebook.com'],
        'tiktok' => ['tiktok.com'],
    ];

    /** Aceita "nome", "@nome" ou o link do perfil. Devolve o nome ou null se vazio. */
    public static function handle(string $network, ?string $input): ?string
    {
        $value = trim((string) $input);
        if ($value === '') {
            return null;
        }

        if (preg_match('~^https?://~i', $value) || str_contains($value, '.com/')) {
            $url = preg_match('~^https?://~i', $value) ? $value : 'https://'.$value;
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $host = preg_replace('/^www\./', '', $host);
            if (! in_array($host, self::HOSTS[$network] ?? [], true)) {
                throw new InvalidArgumentException('host');
            }
            $value = explode('/', trim((string) parse_url($url, PHP_URL_PATH), '/'))[0] ?? '';
        }

        $value = ltrim($value, '@');
        if (! preg_match('/^[A-Za-z0-9._]{1,50}$/', $value)) {
            throw new InvalidArgumentException('handle');
        }

        return $value;
    }

    /** Só links https do Google Maps (ou da página de avaliação do Google). Null se vazio. */
    public static function googleMapsUrl(?string $input): ?string
    {
        $url = trim((string) $input);
        if ($url === '') {
            return null;
        }
        if (strlen($url) > 500 || ! filter_var($url, FILTER_VALIDATE_URL) || strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            throw new InvalidArgumentException('url');
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);
        $google = (bool) preg_match('/^(www\.)?google\.[a-z]{2,3}(\.[a-z]{2})?$/', $host);

        $ok = ($google && str_starts_with($path, '/maps'))
            || preg_match('/^maps\.google\.[a-z]{2,3}(\.[a-z]{2})?$/', $host)
            || $host === 'maps.app.goo.gl'
            || ($host === 'goo.gl' && str_starts_with($path, '/maps'))
            || $host === 'g.page'
            || ($host === 'search.google.com' && str_starts_with($path, '/local/writereview'));

        if (! $ok) {
            throw new InvalidArgumentException('host');
        }

        return $url;
    }
}
