<?php

namespace App\Invoicing;

use App\Models\Restaurant;
use RuntimeException;

/**
 * Moloni: ainda não implementado.
 * A API do Moloni parece exigir um produto já criado no Moloni para cada linha (product_id) e um cliente
 * (customer_id), mas isso só aparece em bibliotecas de terceiros. A documentação oficial de
 * invoiceReceipts/insert tem de ser confirmada numa conta de demonstração antes de escrever este conector.
 */
class MoloniProvider implements InvoicingProvider
{
    public function issueInvoiceReceipt(Restaurant $restaurant, array $document): array
    {
        throw new RuntimeException('A ligação ao Moloni ainda não está disponível.');
    }

    public function check(Restaurant $restaurant): void
    {
        throw new RuntimeException('A ligação ao Moloni ainda não está disponível.');
    }
}
