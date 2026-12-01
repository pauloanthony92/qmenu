<?php

namespace App\Providers;

use App\Payments\FakeGateway;
use App\Payments\PaymentGateway;
use App\Payments\StripeGateway;
use App\Support\CurrentRestaurant;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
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
    }

    public function boot(): void
    {
        // Email de confirmação da conta, em português.
        VerifyEmail::toMailUsing(fn ($user, string $url) => (new MailMessage)
            ->subject('Confirme o seu email na QMenu')
            ->greeting('Olá, '.$user->name.'!')
            ->line('Confirme o seu email para poder publicar o menu do seu restaurante.')
            ->action('Confirmar email', $url)
            ->line('Se não criou uma conta na QMenu, ignore este email.')
            ->salutation('A equipa QMenu'));

        // Os pedidos chegam todos do serviço Astro (mesmo IP), por isso o limite é por restaurante.
        RateLimiter::for('public-api', function (Request $request) {
            return Limit::perMinute(1200)->by('site:'.$request->route('host'));
        });

        RateLimiter::for('public-orders', function (Request $request) {
            // O IP do cliente só é aceite quando o pedido vem do Astro com o segredo interno.
            $secret = (string) config('qmenu.internal_secret');
            $fromWeb = $secret !== '' && hash_equals($secret, (string) $request->header('X-QMenu-Internal'));
            $client = $fromWeb && $request->header('X-QMenu-Client-IP') ? $request->header('X-QMenu-Client-IP') : $request->ip();

            return Limit::perMinute(20)->by('orders:'.$client)
                ->response(fn () => response()->json(['message' => 'Muitos pedidos seguidos. Espere um minuto e tente outra vez.'], 429));
        });
    }
}
