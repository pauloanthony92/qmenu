<?php

namespace App\Payments;

use App\Models\Payment;
use App\Models\Restaurant;
use Illuminate\Support\Str;

/**
 * Pagamentos simulados para desenvolvimento e testes (QMENU_PAYMENTS=fake).
 * O browser mostra botões de simulação em vez do formulário do Stripe.
 */
class FakeGateway implements PaymentGateway
{
    public function createAccount(Restaurant $restaurant): string
    {
        return 'acct_fake_'.$restaurant->id;
    }

    public function onboardingUrl(Restaurant $restaurant, string $returnUrl, string $refreshUrl): string
    {
        return $returnUrl;
    }

    public function chargesEnabled(Restaurant $restaurant): bool
    {
        return true;
    }

    public function createIntent(Restaurant $restaurant, Payment $payment): array
    {
        $id = 'pi_fake_'.Str::lower(Str::random(16));

        return ['id' => $id, 'client_secret' => $id.'_secret'];
    }

    public function clientConfig(Restaurant $restaurant): array
    {
        return ['provider' => 'fake'];
    }
}
