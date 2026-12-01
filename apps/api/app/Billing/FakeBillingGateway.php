<?php

namespace App\Billing;

use App\Models\Restaurant;

/** Mensalidade simulada (desenvolvimento e demonstração): o "checkout" volta logo à QMenu. */
class FakeBillingGateway implements BillingGateway
{
    /** @var list<array{restaurant_id: int, trial_end: ?int, vat_rate: int}> registo para os testes */
    public static array $checkouts = [];

    public function checkoutUrl(Restaurant $restaurant, ?int $trialEnd, string $successUrl, string $cancelUrl): string
    {
        self::$checkouts[] = ['restaurant_id' => $restaurant->id, 'trial_end' => $trialEnd, 'vat_rate' => BillingStatus::vatRate($restaurant)];

        return '/mensalidade/voltar?simulado=1';
    }

    public function portalUrl(Restaurant $restaurant, string $returnUrl): string
    {
        return '/mensalidade';
    }

    public function simulated(): bool
    {
        return true;
    }
}
