<?php

namespace Database\Seeders;

use App\Models\Restaurant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Restaurantes de exemplo, iguais aos dos protótipos (design/prototipo).
 * Taberna do Largo: template Moderno, serviço à mesa.
 * Pastelaria Aurora: template Minimal café, serviço ao balcão.
 */
class DemoRestaurantsSeeder extends Seeder
{
    /** Para apresentações: abertos todos os dias, 24 horas (só o comando qmenu:demo liga isto). */
    public bool $allDay = false;

    public function run(): void
    {
        $this->taberna();
        $this->aurora();
    }

    /** A Taberna do Largo sozinha (também usada pelo comando qmenu:demo-restaurante, em produção). */
    public function taberna(): Restaurant
    {
        $r = Restaurant::updateOrCreate(['slug' => 'taberna'], [
            'name' => 'Taberna do Largo',
            'is_active' => true,
            'published_at' => now(),
            'trial_ends_at' => null,
            'billing_exempt' => true,
            'template' => 'moderno',
            'service_mode' => 'mesa',
            'brand_primary' => '#0F3340',
            'brand_accent' => '#CFEA6E',
            'tagline' => ['pt' => 'Cozinha portuguesa', 'en' => 'Portuguese cooking'],
            'address' => 'Largo do Chafariz 3, Lisboa',
            'phone' => '+351 210 000 000',
            'instagram' => 'tabernadolargo',
            'facebook' => 'tabernadolargo',
            'google_maps_url' => 'https://www.google.com/maps/search/?api=1&query=Largo+do+Chafariz+Lisboa',
            'whatsapp_optin' => true,
            'locales' => ['pt', 'en'],
            'default_locale' => 'pt',
            'payment_methods' => ['mbway', 'card', 'wallet', 'waiter'],
            'tip_percentages' => [5, 10],
            // Encomendas (pagas ao levantar) e reservas ligadas, para se poderem mostrar na demo.
            'takeaway_enabled' => true,
            'takeaway_payment' => 'pickup',
            'takeaway_lead_minutes' => 20,
            'reservations_enabled' => true,
            'reservation_max_party' => 8,
            ...$this->image('capa.webp', 'cover'),
        ]);
        $this->resetMenu($r);

        foreach (range(1, 12) as $n) {
            $r->tables()->firstOrCreate(['label' => (string) $n]);
        }

        if ($this->allDay) {
            $this->openAllDay($r);
        }
        // Terça a domingo, almoço e jantar. Fecha à segunda.
        foreach ($this->allDay ? [] : [0, 2, 3, 4, 5, 6] as $day) {
            $r->openingHours()->create(['weekday' => $day, 'opens' => '12:00', 'closes' => '15:00']);
            $r->openingHours()->create(['weekday' => $day, 'opens' => '19:00', 'closes' => '23:00']);
        }

        $this->menu($r, [
            ['pratos', ['pt' => 'Pratos', 'en' => 'Mains'], [
                ['Polvo à lagareiro', 'Roasted octopus', 'Polvo assado, batata a murro, alho e azeite virgem extra.', 'Roasted octopus, punched potatoes, garlic and extra virgin olive oil.', 1850, 'polvo.webp', 'chef', ['molluscs'], false,
                    [['Acompanhamento', 'Side', true, [['Batata a murro', 'Punched potatoes', 0], ['Batata cozida', 'Boiled potatoes', 0], ['Legumes salteados', 'Sautéed vegetables', 150]]]]],
                ['Bacalhau à Brás', null, 'Batata palha, ovo, cebola e azeitona preta.', 'Shredded cod, straw potatoes, egg, onion and black olives.', 1450, 'bacalhau.webp', null, ['fish', 'eggs'], false, []],
                ['Arroz de pato', 'Duck rice', 'À moda de Braga, com chouriço.', 'Braga style, with chouriço sausage.', 1300, 'pato.webp', null, ['sulphites'], true, []],
            ]],
            ['entradas', ['pt' => 'Entradas', 'en' => 'Starters'], [
                ['Pão, manteiga e azeitonas', 'Bread, butter and olives', 'Pão de mistura do dia.', null, 250, null, null, ['gluten', 'milk'], false, []],
                ['Amêijoas à Bulhão Pato', 'Clams Bulhão Pato', 'Alho, coentros, limão e vinho branco.', 'Garlic, coriander, lemon and white wine.', 1200, null, null, ['molluscs', 'sulphites'], false, []],
            ]],
            ['sobremesas', ['pt' => 'Sobremesas', 'en' => 'Desserts'], [
                ['Pastel de nata', 'Custard tart', 'Com canela à parte.', 'Cinnamon on the side.', 180, null, 'house', ['gluten', 'eggs', 'milk'], false, []],
                ['Arroz doce', 'Rice pudding', 'Receita da casa, com raspa de limão.', 'House recipe, with lemon zest.', 400, null, null, ['milk', 'eggs'], false, []],
            ]],
            ['vinhos', ['pt' => 'Vinhos', 'en' => 'Wine', 'vat' => 23], [
                ['Vinho verde · copo', 'Vinho verde · glass', 'Branco, Minho.', 'White, Minho.', 450, null, null, ['sulphites'], false, []],
            ]],
        ]);

        return $r;
    }

    private function aurora(): void
    {
        $r = Restaurant::updateOrCreate(['slug' => 'aurora'], [
            'name' => 'Pastelaria Aurora',
            'is_active' => true,
            'published_at' => now(),
            'trial_ends_at' => null,
            'billing_exempt' => true,
            'template' => 'minimal',
            'service_mode' => 'balcao',
            'brand_primary' => '#2B3A67',
            'brand_accent' => '#F2B544',
            'tagline' => ['pt' => 'Pastelaria', 'en' => 'Bakery and café'],
            'address' => 'Rua da Graça 41, Lisboa',
            'locales' => ['pt', 'en'],
            'default_locale' => 'pt',
            'payment_methods' => ['waiter'],
            'tip_percentages' => [],
            'split_equal' => false,
            'split_items' => false,
        ]);
        $this->resetMenu($r);

        if ($this->allDay) {
            $this->openAllDay($r);
        }
        foreach ($this->allDay ? [] : range(0, 6) as $day) {
            $r->openingHours()->create(['weekday' => $day, 'opens' => '07:30', 'closes' => '20:00']);
        }

        $this->menu($r, [
            ['cafetaria', ['pt' => 'Cafetaria', 'en' => 'Coffee'], [
                ['Café', 'Espresso', 'Expresso, lote da casa.', 'House blend espresso.', 90, null, null, [], false, []],
                ['Galão', 'Galão (milky coffee)', 'Servido em copo alto.', 'Served in a tall glass.', 160, null, null, ['milk'], false,
                    [['Leite', 'Milk', true, [['Meio-gordo', 'Semi-skimmed', 0], ['Magro', 'Skimmed', 0], ['Bebida de aveia', 'Oat drink', 40]]]]],
                ['Meia de leite', 'Coffee with milk', null, null, 150, null, null, ['milk'], false, []],
                ['Chá', 'Tea', 'Preto, verde ou camomila.', 'Black, green or chamomile.', 180, null, null, [], false, []],
            ]],
            ['pastelaria', ['pt' => 'Pastelaria', 'en' => 'Pastries'], [
                ['Pastel de nata', 'Custard tart', 'Saído do forno de hora a hora.', 'Fresh from the oven every hour.', 130, null, 'house', ['gluten', 'eggs', 'milk'], false, []],
                ['Croissant misto', 'Ham and cheese croissant', 'Fiambre e queijo.', 'Ham and cheese.', 280, null, null, ['gluten', 'milk', 'eggs'], false, []],
                ['Bola de Berlim', 'Berliner', 'Com creme.', 'With custard.', 160, null, null, ['gluten', 'eggs', 'milk'], true, []],
            ]],
            ['salgados', ['pt' => 'Salgados', 'en' => 'Savoury'], [
                ['Tosta mista', 'Toasted sandwich', 'Pão de forma, fiambre e queijo.', 'Ham and cheese.', 350, null, null, ['gluten', 'milk'], false, []],
                ['Rissol de camarão', 'Shrimp rissole', null, null, 180, null, null, ['gluten', 'crustaceans', 'milk'], false, []],
            ]],
            ['sumos', ['pt' => 'Sumos', 'en' => 'Juices'], [
                ['Sumo de laranja natural', 'Fresh orange juice', 'Espremido na hora.', 'Freshly squeezed.', 300, null, null, [], false, []],
            ]],
        ]);
    }

    private function openAllDay(Restaurant $r): void
    {
        foreach (range(0, 6) as $day) {
            $r->openingHours()->create(['weekday' => $day, 'opens' => '00:00', 'closes' => '00:00']); // 24 horas, sem minuto fechado à meia-noite
        }
    }

    private function resetMenu(Restaurant $r): void
    {
        $r->openingHours()->delete();
        $r->categories()->get()->each->delete();
    }

    /**
     * @param  array<int, array{0:string,1:array,2:array}>  $categories
     *                                                                   Prato: [nome pt, nome en, descr pt, descr en, preço, foto, etiqueta, alergénios, esgotado, grupos de opções]
     */
    private function menu(Restaurant $r, array $categories): void
    {
        foreach ($categories as $ci => [$slug, $name, $dishes]) {
            $vat = $name['vat'] ?? 13;
            unset($name['vat']);
            $category = $r->categories()->create(['slug' => $slug, 'name' => $name, 'position' => $ci, 'vat_rate' => $vat]);

            foreach ($dishes as $di => [$pt, $en, $descPt, $descEn, $price, $photo, $tag, $allergens, $soldOut, $groups]) {
                $dish = $category->dishes()->create([
                    'restaurant_id' => $r->id,
                    'name' => array_filter(['pt' => $pt, 'en' => $en]),
                    'description' => $descPt ? array_filter(['pt' => $descPt, 'en' => $descEn]) : null,
                    'price_cents' => $price,
                    'tag' => $tag,
                    'allergens' => $allergens,
                    'sold_out' => $soldOut,
                    'position' => $di,
                    ...($photo ? $this->image($photo, 'photo') : []),
                ]);

                foreach ($groups as $gi => [$gPt, $gEn, $required, $options]) {
                    $group = $dish->optionGroups()->create(['name' => ['pt' => $gPt, 'en' => $gEn], 'required' => $required, 'position' => $gi]);
                    foreach ($options as $oi => [$oPt, $oEn, $extra]) {
                        $group->options()->create(['name' => ['pt' => $oPt, 'en' => $oEn], 'extra_cents' => $extra, 'position' => $oi]);
                    }
                }
            }
        }
    }

    /** Copia uma foto do protótipo para o disco público e devolve caminho e dimensões. */
    private function image(string $file, string $prefix): array
    {
        // As fotos vão com o código (também no servidor); em desenvolvimento servem as do protótipo.
        $source = database_path('seeders/demo-img/'.$file);
        if (! is_file($source)) {
            $source = base_path('../../design/prototipo/img/'.$file);
        }
        if (! is_file($source)) {
            return [];
        }

        $path = 'demo/'.$file;
        Storage::disk('public')->put($path, file_get_contents($source));
        [$w, $h] = getimagesize($source) ?: [0, 0];

        return ["{$prefix}_path" => $path, "{$prefix}_width" => $w, "{$prefix}_height" => $h];
    }
}
