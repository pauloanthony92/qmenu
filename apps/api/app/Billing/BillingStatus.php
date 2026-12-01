<?php

namespace App\Billing;

use App\Enums\BillingState;
use App\Models\Restaurant;

/** Lê o estado da mensalidade a partir das colunas do restaurante. */
class BillingStatus
{
    public static function for(Restaurant $r): BillingState
    {
        return match (true) {
            (bool) $r->billing_exempt => BillingState::Exempt,
            $r->offline_at !== null => BillingState::Offline,
            $r->suspended_at !== null => BillingState::Suspended,
            $r->subscription_status === 'past_due' => BillingState::PastDue,
            in_array($r->subscription_status, ['active', 'canceled'], true) => BillingState::Active,
            default => BillingState::Trial,
        };
    }

    /** Dias que faltam do período grátis (arredondado para cima); null fora do período grátis. */
    public static function trialDaysLeft(Restaurant $r): ?int
    {
        if (self::for($r) !== BillingState::Trial || ! $r->trial_ends_at) {
            return null;
        }

        return max(0, (int) ceil(now()->diffInSeconds($r->trial_ends_at, false) / 86400));
    }

    public static function vatRate(Restaurant $r): int
    {
        $rates = config('qmenu.billing.vat');

        return (int) ($rates[$r->billing_region ?? 'continente'] ?? $rates['continente']);
    }

    /** @return array{net: int, vat: int, total: int} em cêntimos */
    public static function price(Restaurant $r): array
    {
        $net = (int) config('qmenu.billing.price_cents');
        $vat = (int) round($net * self::vatRate($r) / 100);

        return ['net' => $net, 'vat' => $vat, 'total' => $net + $vat];
    }
}
