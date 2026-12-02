<?php

namespace App\Http\Middleware;

use App\Support\CurrentRestaurant;
use App\Support\OnboardingProgress;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'publicUrl' => config('qmenu.public_url'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user(),
                'email_verified' => (bool) $request->user()?->hasVerifiedEmail(),
                'is_super_admin' => (bool) $request->user()?->is_super_admin,
            ],
            'pending_orders' => fn () => ($r = app(CurrentRestaurant::class)->get()) && $r->confirm_orders ? \App\Models\Order::where('restaurant_id', $r->id)->where('status', \App\Enums\OrderStatus::Pending)->count() : 0,
            'pending_reservations' => fn () => ($r = app(CurrentRestaurant::class)->get()) && $r->reservations_enabled ? \App\Models\Reservation::where('restaurant_id', $r->id)->where('status', 'pending')->count() : 0,
            'waiter_calls' => fn () => ($r = app(CurrentRestaurant::class)->get()) ? \App\Models\WaiterCall::open()->where('restaurant_id', $r->id)->count() : 0,
            'restaurant' => fn () => ($r = app(CurrentRestaurant::class)->get()) ? [
                'id' => $r->id,
                'name' => $r->name,
                'slug' => $r->slug,
                'service' => $r->service_mode->value,
                'confirm_orders' => (bool) $r->confirm_orders,
                'site_url' => $r->siteUrl(),
                'role' => $r->pivot?->role,
            ] : null,
            'restaurants' => fn () => $request->user()?->restaurants()->orderBy('restaurants.name')->get(['restaurants.id', 'restaurants.name'])
                ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])->values() ?? [],
            // Primeiros passos: só enquanto o menu não está publicado (e só para quem o pode publicar).
            'onboarding' => function () use ($request) {
                $current = app(CurrentRestaurant::class);
                $r = $current->get();

                return $r && ! $r->is_active && in_array($current->role()?->value, ['owner', 'manager'], true)
                    ? OnboardingProgress::for($r, $request->user())
                    : null;
            },
            // Aviso da mensalidade no topo do painel (só para o dono): fim do período grátis, pagamento em falta, suspensão.
            'billing' => function () {
                $current = app(CurrentRestaurant::class);
                $r = $current->get();
                if (! $r || $current->role()?->value !== 'owner') {
                    return null;
                }
                $state = \App\Billing\BillingStatus::for($r);
                $days = \App\Billing\BillingStatus::trialDaysLeft($r);
                $warn = ($state === \App\Enums\BillingState::Trial && $days !== null && $days <= 4)
                    || in_array($state, [\App\Enums\BillingState::PastDue, \App\Enums\BillingState::Suspended, \App\Enums\BillingState::Offline], true);

                return $warn ? ['state' => $state->value, 'trial_days_left' => $days] : null;
            },
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'selected' => fn () => $request->session()->get('selected'),
                'recovery_codes' => fn () => $request->session()->get('recovery_codes'),
            ],
        ]);
    }
}
