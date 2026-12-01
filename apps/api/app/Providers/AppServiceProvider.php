<?php

namespace App\Providers;

use App\Payments\FakeGateway;
use App\Payments\PaymentGateway;
use App\Payments\StripeGateway;
use App\Support\CurrentRestaurant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentRestaurant::class);

        $this->app->bind(PaymentGateway::class, fn () => config('qmenu.payments') === 'fake'
            ? new FakeGateway
            : new StripeGateway);

        $this->app->bind(\App\Billing\BillingGateway::class, fn () => config('qmenu.billing.driver') === 'fake'
            ? new \App\Billing\FakeBillingGateway
            : new \App\Billing\StripeBillingGateway);
    }

    public function boot(): void
    {
        // Os pedidos chegam todos do serviço Astro (mesmo IP), por isso o limite é por restaurante.
        RateLimiter::for('public-api', function (Request $request) {
            return Limit::perMinute(1200)->by('site:'.$request->route('host'));
        });

        RateLimiter::for('public-orders', function (Request $request) {
            $client = \App\Support\ClientIp::from($request);

            return Limit::perMinute(20)->by('orders:'.$client)
                ->response(fn () => response()->json(['message' => 'Muitos pedidos seguidos. Espere um minuto e tente outra vez.'], 429));
        });

        // WhatsApp para promoções: poucos envios por pessoa e um teto por restaurante.
        RateLimiter::for('whatsapp', function (Request $request) {
            $tooMany = fn () => response()->json(['message' => 'Muitos pedidos seguidos. Tente outra vez mais tarde.'], 429);

            return [
                Limit::perMinute(5)->by('wa-ip:'.\App\Support\ClientIp::from($request))->response($tooMany),
                Limit::perHour(300)->by('wa-site:'.$request->route('host'))->response($tooMany),
            ];
        });

        RateLimiter::for('waiter', function (Request $request) {
            return Limit::perMinute(6)->by('waiter:'.\App\Support\ClientIp::from($request))
                ->response(fn () => response()->json(['message' => 'Muitos pedidos seguidos. Espere um minuto e tente outra vez.'], 429));
        });

        // Formulário da página pública: poucos pedidos por pessoa (os envios com erros também contam).
        RateLimiter::for('demo-requests', function (Request $request) {
            return Limit::perHour(10)->by('demo:'.\App\Support\ClientIp::from($request))
                ->response(fn () => response()->json(['message' => 'Muitos pedidos seguidos. Tente outra vez mais tarde.'], 429));
        });
    }
}
