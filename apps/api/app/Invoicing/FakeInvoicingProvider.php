<?php

namespace App\Invoicing;

use App\Models\Restaurant;

/** Faturação simulada para desenvolvimento e testes (QMENU_INVOICING=fake). Não tem validade fiscal. */
class FakeInvoicingProvider implements InvoicingProvider
{
    /** @var array<int, array> documentos "emitidos", para os testes verificarem */
    public static array $issued = [];

    public function issueInvoiceReceipt(Restaurant $restaurant, array $document): array
    {
        static::$issued[] = $document;
        $n = 1286 + count(static::$issued);

        return ['number' => "FR SIM/{$n}", 'atcud' => "SIMULADO-{$n}", 'url' => null];
    }

    public function check(Restaurant $restaurant): void {}
}
