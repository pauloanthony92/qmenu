<?php

namespace App\Payments;

use App\Models\Payment;
use App\Models\Restaurant;

/** Fornecedor de pagamentos. Produção: Stripe Connect. Testes e desenvolvimento: Fake. */
interface PaymentGateway
{
    /** Cria a conta do restaurante no fornecedor e devolve o id. */
    public function createAccount(Restaurant $restaurant): string;

    /** Endereço para o restaurante completar o registo (identidade, IBAN) no fornecedor. */
    public function onboardingUrl(Restaurant $restaurant, string $returnUrl, string $refreshUrl): string;

    /** A conta já pode receber pagamentos? */
    public function chargesEnabled(Restaurant $restaurant): bool;

    /**
     * Cria a intenção de pagamento na conta do restaurante (cobrança direta).
     *
     * @return array{id: string, client_secret: string}
     */
    public function createIntent(Restaurant $restaurant, Payment $payment): array;

    /** Dados que o browser precisa para mostrar o formulário de pagamento. */
    public function clientConfig(Restaurant $restaurant): array;
}
