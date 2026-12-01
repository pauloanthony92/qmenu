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

    /** Pausa a cobrança (ação da QMenu). Sem subscrição, não faz nada. */
    public function pauseCollection(\App\Models\Restaurant $restaurant): void;

    /** Retoma a cobrança pausada e devolve o fim do período em curso (até onde fica "pago"). Sem subscrição, null. */
    public function resumeCollection(\App\Models\Restaurant $restaurant): ?\Carbon\CarbonImmutable;

    /** Cancela no fim do período já pago (isenção). Sem subscrição, não faz nada. */
    public function cancelAtPeriodEnd(\App\Models\Restaurant $restaurant): void;
}
