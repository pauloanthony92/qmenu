<?php

namespace App\Invoicing;

use App\Models\Restaurant;

/**
 * Software de faturação certificado do restaurante. A QMenu envia os dados;
 * o documento (fatura-recibo com ATCUD) é emitido pelo software.
 */
interface InvoicingProvider
{
    /**
     * @param  array{date: string, nif: ?string, email: ?string, reference: string, lines: array<int, array{name: string, gross_cents: int, vat_rate: int, quantity: int}>}  $document
     * @return array{number: string, atcud: ?string, url: ?string}
     */
    public function issueInvoiceReceipt(Restaurant $restaurant, array $document): array;

    /** Testa a ligação com as credenciais do restaurante (ecrã de configuração do painel). */
    public function check(Restaurant $restaurant): void;
}
