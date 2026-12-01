<?php

namespace App\Actions;

use App\Models\Restaurant;
use App\Models\User;
use App\Support\CurrentRestaurant;
use App\Support\SampleMenu;
use Illuminate\Support\Facades\DB;

/** Cria um restaurante novo (por publicar) para o dono, com menu de exemplo e 14 dias grátis. */
class CreateRestaurant
{
    public function __construct(private CurrentRestaurant $current) {}

    /**
     * @param  array{name: string, service_mode: 'mesa'|'balcao', slug: string, address?: ?string, phone?: ?string, nif: string, locales: string[], hours: array<int, array{weekday: int, opens: string, closes: string}>}  $data
     */
    public function handle(User $owner, array $data): Restaurant
    {
        $restaurant = DB::transaction(function () use ($owner, $data) {
            $counter = $data['service_mode'] === 'balcao';
            $locales = array_values(array_intersect(['pt', 'en'], $data['locales'] ?? ['pt']));

            $restaurant = Restaurant::create([
                'name' => $data['name'],
                'slug' => $data['slug'],
                'service_mode' => $data['service_mode'],
                'template' => $counter ? 'minimal' : 'moderno',
                'brand_primary' => '#173F35',
                'brand_accent' => '#D97736',
                'address' => $data['address'] ?? null,
                'phone' => $data['phone'] ?? null,
                'nif' => $data['nif'],
                'locales' => $locales ?: ['pt'],
                'default_locale' => 'pt',
                'timezone' => 'Europe/Lisbon',
                'ordering_enabled' => true,
                'payment_methods' => ['mbway', 'card', 'wallet', 'waiter'],
                'tip_percentages' => [5, 10],
                'is_active' => false,
                'trial_ends_at' => now()->addDays(14),
            ]);

            $owner->restaurants()->attach($restaurant->id, ['role' => 'owner']);
            foreach ($data['hours'] as $p) {
                $restaurant->openingHours()->create(['weekday' => $p['weekday'], 'opens' => $p['opens'], 'closes' => $p['closes']]);
            }
            if (! $counter) {
                foreach (range(1, 12) as $n) {
                    $restaurant->tables()->create(['label' => (string) $n]);
                }
            }
            SampleMenu::seed($restaurant);

            return $restaurant;
        });

        if (request()->hasSession()) {
            $this->current->switchTo($restaurant);
        }

        return $restaurant;
    }
}
