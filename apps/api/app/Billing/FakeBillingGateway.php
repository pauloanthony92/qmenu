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

    /** @var list<array{0: string, 1: int}> chamadas registadas (testes) */
    public static array $calls = [];

    /** Para os testes simularem o Stripe em baixo. */
    public static bool $fail = false;

    private function call(string $method, Restaurant $restaurant): void
    {
        if (! $restaurant->stripe_subscription_id) {
            return;
        }
        if (self::$fail) {
            throw new \RuntimeException('Stripe simulado em baixo.');
        }
        self::$calls[] = [$method, $restaurant->id];
    }

    public function pauseCollection(Restaurant $restaurant): void
    {
        $this->call('pauseCollection', $restaurant);
    }

    public function resumeCollection(Restaurant $restaurant): ?\Carbon\CarbonImmutable
    {
        $this->call('resumeCollection', $restaurant);

        return $restaurant->stripe_subscription_id ? now()->toImmutable()->addMonth() : null;
    }

    public function cancelAtPeriodEnd(Restaurant $restaurant): void
    {
        $this->call('cancelAtPeriodEnd', $restaurant);
    }
}
