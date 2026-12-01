<?php

namespace Tests\Feature;

use App\Models\Dish;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\TableToken;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SuspensionTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $taberna;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null, 'qmenu.payments' => 'fake']);
        Storage::fake('public');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-29 20:30', 'Europe/Lisbon'));
        $this->seed(DemoRestaurantsSeeder::class);
        $this->taberna = Restaurant::where('slug', 'taberna')->first();
        $this->taberna->update(['billing_exempt' => false]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function order()
    {
        $table = $this->taberna->tables()->where('label', '12')->first();

        return $this->postJson('/api/public/v1/sites/taberna.qmenu.pt/orders', [
            'table' => ['label' => '12', 'token' => TableToken::for($table)],
            'items' => [['dish_id' => Dish::whereJsonContains('name->pt', 'Bacalhau à Brás')->value('id'), 'quantity' => 1]],
        ]);
    }

    private function owner(): User
    {
        $user = User::factory()->create();
        $user->restaurants()->attach($this->taberna->id, ['role' => 'owner']);

        return $user;
    }

    public function test_suspended_restaurant_shows_the_menu_but_refuses_orders(): void
    {
        $this->taberna->update(['suspended_at' => now()]);

        $this->getJson('/api/public/v1/sites/taberna.qmenu.pt')->assertOk()->assertJsonPath('ordering.enabled', false);
        $this->order()->assertStatus(422)->assertJsonPath('errors.ordering.0', 'Os pedidos estão fechados neste momento.');
    }

    public function test_suspended_panel_only_opens_the_subscription_page(): void
    {
        $this->taberna->update(['suspended_at' => now()]);
        $owner = $this->owner();

        $this->actingAs($owner)->get('/pedidos/sala')->assertOk(); // a equipa acaba o serviço em curso
        $this->actingAs($owner)->get('/menu')->assertRedirect('/mensalidade');
        $this->actingAs($owner)->get('/mesas')->assertRedirect('/mensalidade');
        $this->actingAs($owner)->get('/settings/profile')->assertOk();
    }

    public function test_offline_site_answers_gone(): void
    {
        $this->taberna->update(['suspended_at' => now()->subDays(31), 'offline_at' => now()]);

        $this->getJson('/api/public/v1/sites/taberna.qmenu.pt')->assertStatus(410)->assertJsonPath('message', 'Este menu já não está disponível.');
        $this->order()->assertStatus(410);
    }

    public function test_active_and_trial_restaurants_are_unaffected(): void
    {
        $this->taberna->update(['trial_ends_at' => now()->addDays(3)]);

        $this->getJson('/api/public/v1/sites/taberna.qmenu.pt')->assertOk()->assertJsonPath('ordering.enabled', true);
        $this->order()->assertCreated();
        $this->actingAs($this->owner())->get('/pedidos/sala')->assertOk();
    }
}
