<?php

namespace App\Support;

use App\Enums\ServiceMode;
use App\Models\Restaurant;
use App\Models\User;

/** Primeiros passos de um restaurante novo, até publicar o menu. */
class OnboardingProgress
{
    /**
     * @return array{steps: list<array{key: string, title: string, done: bool, href: string, optional: bool}>, done: int, total: int, can_publish: bool, blockers: list<string>, published: bool}
     */
    public static function for(Restaurant $r, User $user): array
    {
        $hasHours = $r->openingHours()->exists();
        $menuDone = ! $r->dishes()->where('is_sample', true)->exists()
            && $r->dishes()->where('price_cents', '>', 0)->count() >= 3;
        $atTables = $r->service_mode === ServiceMode::Mesa;

        $steps = array_values(array_filter([
            ['key' => 'details', 'title' => 'Dados e horário', 'done' => $hasHours, 'href' => '/horario', 'optional' => false],
            ['key' => 'menu', 'title' => 'O seu menu', 'done' => $menuDone, 'href' => '/menu', 'optional' => false],
            ['key' => 'appearance', 'title' => 'Aparência', 'done' => $r->appearance_saved_at !== null, 'href' => '/aparencia', 'optional' => false],
            $atTables ? ['key' => 'tables', 'title' => 'Mesas e QR', 'done' => $r->qr_printed_at !== null, 'href' => '/mesas', 'optional' => false] : null,
            ['key' => 'payments', 'title' => 'Pagamentos e faturação', 'done' => $r->stripe_charges_enabled || config('qmenu.payments') === 'fake' || $r->pay_at_waiter_chosen_at !== null, 'href' => '/pagamentos', 'optional' => true],
            ['key' => 'publish', 'title' => 'Publicar', 'done' => (bool) $r->is_active, 'href' => '/primeiros-passos', 'optional' => false],
        ]));

        $blockers = array_values(array_filter([
            $user->hasVerifiedEmail() ? null : 'Confirme o seu email.',
            $menuDone ? null : 'Substitua os pratos de exemplo e tenha pelo menos 3 pratos com preço.',
            $hasHours ? null : 'Indique o horário.',
        ]));

        return [
            'steps' => $steps,
            'done' => count(array_filter($steps, fn ($s) => $s['done'])),
            'total' => count($steps),
            'can_publish' => $blockers === [],
            'blockers' => $blockers,
            'published' => (bool) $r->is_active,
        ];
    }
}
