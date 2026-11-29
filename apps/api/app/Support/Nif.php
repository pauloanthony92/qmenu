<?php

namespace App\Support;

/** Número de Identificação Fiscal português: 9 dígitos, com dígito de controlo (módulo 11). */
class Nif
{
    public static function valid(?string $nif): bool
    {
        if (! is_string($nif) || ! preg_match('/^(?:[1235689]\d{8}|45\d{7}|7\d{8})$/', $nif)) {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 8; $i++) {
            $sum += (int) $nif[$i] * (9 - $i);
        }
        $check = 11 - ($sum % 11);

        return ($check >= 10 ? 0 : $check) === (int) $nif[8];
    }
}
