<?php

namespace App\Billing;

use App\Models\Restaurant;

/** Cobrança da mensalidade da QMenu (não é o Stripe Connect dos restaurantes). */
interface BillingGateway
{
    /**
     * Página de pagamento para adicionar o cartão e começar a subscrição.
     * A primeira cobrança é em $trialEnd (fim do período grátis) quando não é null.
     */
    public function checkoutUrl(Restaurant $restaurant, ?int $trialEnd, string $successUrl, string $cancelUrl): string;

    /** Portal para gerir o cartão, ver faturas do Stripe ou cancelar. */
    public function portalUrl(Restaurant $restaurant, string $returnUrl): string;

    public function simulated(): bool;
}
