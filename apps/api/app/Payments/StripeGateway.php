<?php

namespace App\Payments;

use App\Models\Payment;
use App\Models\Restaurant;
use RuntimeException;
use Stripe\StripeClient;

/**
 * Stripe Connect com cobranças diretas: o pagamento é feito na conta do restaurante,
 * que é o comerciante. A QMenu nunca guarda o dinheiro.
 * MB WAY exige a capacidade mb_way_payments ativa na conta ligada.
 */
class StripeGateway implements PaymentGateway
{
    private ?StripeClient $client = null;

    /** O cliente só é criado quando é usado: sem STRIPE_SECRET o resto da app continua a funcionar. */
    private function stripe(): StripeClient
    {
        $secret = (string) config('services.stripe.secret');
        if ($secret === '') {
            throw new RuntimeException('O Stripe não está configurado (STRIPE_SECRET).');
        }

        return $this->client ??= new StripeClient($secret);
    }

    public function createAccount(Restaurant $restaurant): string
    {
        $account = $this->stripe()->accounts->create([
            'type' => 'standard',
            'country' => 'PT',
            'email' => $restaurant->email,
            'business_profile' => ['name' => $restaurant->name, 'mcc' => '5812', 'url' => $restaurant->siteUrl()],
            'metadata' => ['qmenu_restaurant_id' => (string) $restaurant->id],
        ]);

        return $account->id;
    }

    public function onboardingUrl(Restaurant $restaurant, string $returnUrl, string $refreshUrl): string
    {
        return $this->stripe()->accountLinks->create([
            'account' => $restaurant->stripe_account_id,
            'type' => 'account_onboarding',
            'return_url' => $returnUrl,
            'refresh_url' => $refreshUrl,
        ])->url;
    }

    public function chargesEnabled(Restaurant $restaurant): bool
    {
        return (bool) $this->stripe()->accounts->retrieve($restaurant->stripe_account_id)->charges_enabled;
    }

    public function createIntent(Restaurant $restaurant, Payment $payment): array
    {
        $params = [
            'amount' => $payment->amount_cents + $payment->tip_cents,
            'currency' => 'eur',
            // MB WAY por API tem o seu próprio tipo; cartão cobre também Apple Pay e Google Pay.
            'payment_method_types' => [$payment->method === 'mbway' ? 'mb_way' : 'card'],
            'description' => $payment->order_id
                ? "{$restaurant->name} · encomenda nº {$payment->order->number}"
                : "{$restaurant->name} · mesa {$payment->session->table->label}",
            'metadata' => [
                'qmenu_payment_id' => $payment->public_id,
                'qmenu_restaurant_id' => (string) $restaurant->id,
            ],
        ];
        if ($payment->email) {
            $params['receipt_email'] = $payment->email;
        }
        if (($fee = (int) round(($payment->amount_cents) * config('services.stripe.platform_fee_bps', 0) / 10000)) > 0) {
            $params['application_fee_amount'] = $fee;
        }

        $intent = $this->stripe()->paymentIntents->create($params, [
            'stripe_account' => $restaurant->stripe_account_id,
            'idempotency_key' => 'qmenu-'.$payment->public_id,
        ]);

        return ['id' => $intent->id, 'client_secret' => $intent->client_secret];
    }

    public function clientConfig(Restaurant $restaurant): array
    {
        return ['provider' => 'stripe', 'publishable_key' => config('services.stripe.key'), 'account' => $restaurant->stripe_account_id];
    }
}
