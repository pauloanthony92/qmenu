<?php

namespace App\Support;

use App\Enums\ServiceMode;
use App\Models\Restaurant;

/** Menu de exemplo para o dono substituir (em vez de começar com o menu vazio). */
class SampleMenu
{
    public const DESCRIPTION = ['pt' => 'Exemplo: substitua pelo seu prato.', 'en' => 'Sample: replace with your own dish.'];

    public static function seed(Restaurant $restaurant): void
    {
        $menu = $restaurant->service_mode === ServiceMode::Balcao
            ? [
                ['cafetaria', ['pt' => 'Cafetaria', 'en' => 'Coffee'], [
                    [['pt' => 'Café', 'en' => 'Espresso'], 90],
                    [['pt' => 'Galão', 'en' => 'Milky coffee'], 160],
                    [['pt' => 'Chá', 'en' => 'Tea'], 150],
                ]],
                ['pastelaria', ['pt' => 'Pastelaria', 'en' => 'Pastries'], [
                    [['pt' => 'Pastel de nata', 'en' => 'Custard tart'], 130],
                    [['pt' => 'Croissant', 'en' => 'Croissant'], 180],
                    [['pt' => 'Tosta mista', 'en' => 'Toasted sandwich'], 350],
                ]],
            ]
            : [
                ['entradas', ['pt' => 'Entradas', 'en' => 'Starters'], [
                    [['pt' => 'Pão e azeitonas', 'en' => 'Bread and olives'], 250],
                    [['pt' => 'Sopa do dia', 'en' => 'Soup of the day'], 300],
                    [['pt' => 'Queijo da serra', 'en' => 'Serra cheese'], 850],
                ]],
                ['pratos', ['pt' => 'Pratos', 'en' => 'Mains'], [
                    [['pt' => 'Prato do dia', 'en' => 'Dish of the day'], 1100],
                    [['pt' => 'Peixe grelhado', 'en' => 'Grilled fish'], 1450],
                    [['pt' => 'Bitoque', 'en' => 'Steak with egg'], 1250],
                ]],
            ];

        foreach ($menu as $ci => [$slug, $name, $dishes]) {
            $category = $restaurant->categories()->create(['slug' => $slug, 'name' => $name, 'position' => $ci]);
            foreach ($dishes as $di => [$dishName, $price]) {
                $category->dishes()->create([
                    'restaurant_id' => $restaurant->id,
                    'name' => $dishName,
                    'description' => self::DESCRIPTION,
                    'price_cents' => $price,
                    'allergens' => [],
                    'position' => $di,
                    'is_sample' => true,
                ]);
            }
        }
    }
}
