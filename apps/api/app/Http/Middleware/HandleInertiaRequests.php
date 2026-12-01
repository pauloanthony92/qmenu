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
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user(),
                'email_verified' => (bool) $request->user()?->hasVerifiedEmail(),
            ],
            'restaurant' => fn () => ($r = app(CurrentRestaurant::class)->get()) ? [
                'id' => $r->id,
                'name' => $r->name,
                'slug' => $r->slug,
                'service' => $r->service_mode->value,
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
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'selected' => fn () => $request->session()->get('selected'),
            ],
        ]);
    }
}
