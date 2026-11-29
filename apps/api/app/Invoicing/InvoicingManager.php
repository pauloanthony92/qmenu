<?php

namespace App\Invoicing;

use App\Models\Restaurant;
use RuntimeException;

/** Escolhe o software de faturação ligado pelo restaurante. */
class InvoicingManager
{
    public function for(Restaurant $restaurant): InvoicingProvider
    {
        if (config('qmenu.invoicing') === 'fake') {
            return app(FakeInvoicingProvider::class);
        }

        return match ($restaurant->invoicing_provider) {
            'invoicexpress' => app(InvoiceXpressProvider::class),
            'moloni' => app(MoloniProvider::class),
            default => throw new RuntimeException('O restaurante ainda não ligou um programa de faturação.'),
        };
    }
}
