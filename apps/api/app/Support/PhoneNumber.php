<?php

namespace App\Support;

/** Números de telemóvel em formato internacional E.164 (+351912345678). */
class PhoneNumber
{
    /** Junta o indicativo e o número como o cliente os escreveu. Null se não parecer um número válido. */
    public static function e164(string $country, string $number): ?string
    {
        $cc = preg_replace('/\D/', '', $country);
        if ($cc === '' || strlen($cc) > 3 || $cc[0] === '0') {
            return null;
        }

        $raw = trim($number);
        $digits = preg_replace('/\D/', '', $raw);
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($raw, '+')) {
            $full = $digits;                       // já vem com o indicativo
        } elseif (str_starts_with($digits, '00')) {
            $full = substr($digits, 2);            // 00351…
        } elseif (str_starts_with($digits, $cc) && ! str_starts_with($digits, '0') && strlen($digits) - strlen($cc) >= 8) {
            $full = $digits;                       // indicativo escrito sem + (351 912 345 678)
        } else {
            $full = $cc.ltrim($digits, '0');       // número nacional (sem o 0 inicial, como no Reino Unido)
        }

        $national = str_starts_with($full, $cc) ? substr($full, strlen($cc)) : null;
        if ($national === null || strlen($national) < 6 || strlen($national) > 14 || strlen($full) > 15) {
            return null;
        }
        // Portugal: telemóveis têm 9 dígitos e começam por 9 (os fixos não têm WhatsApp).
        if ($cc === '351' && ! preg_match('/^9\d{8}$/', $national)) {
            return null;
        }

        return '+'.$full;
    }
}
