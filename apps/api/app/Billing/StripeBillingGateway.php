<?php

namespace App\Billing;

use App\Models\Restaurant;
use RuntimeException;
use Stripe\StripeClient;

/** Mensalidade pelo Stripe Billing da conta da QMenu. */
class StripeBillingGateway implements BillingGateway
{
    private ?StripeClient $client = null;

    private function stripe(): StripeClient
    {
        $secret = (string) config('services.stripe.secret');
        if ($secret === '') {
            throw new RuntimeException('O Stripe não está configurado (STRIPE_SECRET).');
        }

        return $this->client ??= new StripeClient($secret);
    }

    /** Cria ou atualiza o cliente do Stripe com os dados de faturação do restaurante. */
    private function customer(Restaurant $r): string
    {
        $owner = $r->users()->wherePivot('role', 'owner')->orderBy('users.id')->first();
        $data = [
            'name' => $r->legal_name,
            'email' => $owner?->email,
            'address' => ['line1' => $r->billing_address, 'postal_code' => $r->billing_postcode, 'city' => $r->billing_city, 'country' => 'PT'],
            'metadata' => ['restaurant_id' => (string) $r->id],
            'preferred_locales' => ['pt-PT'],
        ];

        if ($r->stripe_customer_id) {
            $this->stripe()->customers->update($r->stripe_customer_id, $data);

            return $r->stripe_customer_id;
        }

        $customer = $this->stripe()->customers->create($data + ['tax_id_data' => [['type' => 'eu_vat', 'value' => 'PT'.$r->nif]]]);
        $r->forceFill(['stripe_customer_id' => $customer->id])->saveQuietly();

        return $customer->id;
    }

    public function checkoutUrl(Restaurant $restaurant, ?int $trialEnd, string $successUrl, string $cancelUrl): string
    {
        $price = (string) config('qmenu.billing.stripe_price_id');
        $taxRate = config('qmenu.billing.stripe_tax_rates.'.($restaurant->billing_region ?? 'continente'));
        if ($price === '' || ! $taxRate) {
            throw new RuntimeException('A mensalidade não está configurada (QMENU_BILLING_STRIPE_PRICE e taxas de IVA).');
        }

        $session = $this->stripe()->checkout->sessions->create([
            'mode' => 'subscription',
            'customer' => $this->customer($restaurant),
            'line_items' => [['price' => $price, 'quantity' => 1, 'tax_rates' => [$taxRate]]],
            'payment_method_collection' => 'always',
            'subscription_data' => array_filter([
                'trial_end' => $trialEnd,
                'metadata' => ['restaurant_id' => (string) $restaurant->id],
            ]),
            'metadata' => ['restaurant_id' => (string) $restaurant->id],
            'locale' => 'pt',
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ]);

        return $session->url;
    }

    public function portalUrl(Restaurant $restaurant, string $returnUrl): string
    {
        return $this->stripe()->billingPortal->sessions->create([
            'customer' => $this->customer($restaurant),
            'return_url' => $returnUrl,
            'locale' => 'pt',
        ])->url;
    }

    public function simulated(): bool
    {
        return false;
    }

    public function pauseCollection(Restaurant $restaurant): void
    {
        if ($restaurant->stripe_subscription_id) {
            // void: o Stripe não cobra nem deixa faturas por pagar enquanto estiver em pausa.
            $this->stripe()->subscriptions->update($restaurant->stripe_subscription_id, ['pause_collection' => ['behavior' => 'void']]);
        }
    }

    public function resumeCollection(Restaurant $restaurant): ?\Carbon\CarbonImmutable
    {
        if (! $restaurant->stripe_subscription_id) {
            return null;
        }
        $sub = $this->stripe()->subscriptions->update($restaurant->stripe_subscription_id, ['pause_collection' => '']);
        // Fim do período em curso (nas versões recentes da API está nos itens).
        $end = $sub->current_period_end ?? ($sub->items->data[0]->current_period_end ?? null);

        return $end ? \Carbon\CarbonImmutable::createFromTimestamp($end) : null;
    }

    public function cancelAtPeriodEnd(Restaurant $restaurant): void
    {
        if ($restaurant->stripe_subscription_id) {
            $this->stripe()->subscriptions->update($restaurant->stripe_subscription_id, ['cancel_at_period_end' => true]);
        }
    }
}
