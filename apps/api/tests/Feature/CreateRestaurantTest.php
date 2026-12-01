<?php

namespace Tests\Feature;

use App\Actions\CreateRestaurant;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\Subdomain;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CreateRestaurantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null]);
        Storage::fake('public');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 10:00', 'Europe/Lisbon'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function data(array $over = []): array
    {
        return $over + [
            'name' => 'Tasca do Zé',
            'service_mode' => 'mesa',
            'slug' => 'tasca-do-ze',
            'address' => 'Rua Direita 1, Porto',
            'phone' => '+351 220 000 000',
            'nif' => '503504564',
            'locales' => ['pt', 'en'],
            'hours' => [['weekday' => 2, 'opens' => '12:00', 'closes' => '15:00'], ['weekday' => 2, 'opens' => '19:00', 'closes' => '23:00']],
        ];
    }

    public function test_creates_an_unpublished_restaurant_with_sample_menu_tables_and_trial(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);

        $r = app(CreateRestaurant::class)->handle($owner, $this->data());

        $this->assertFalse($r->is_active);
        $this->assertSame('moderno', $r->template->value);
        $this->assertSame('503504564', $r->nif);
        $this->assertSame(12, $r->tables()->count());
        $this->assertSame(2, $r->categories()->count());
        $this->assertSame(6, $r->dishes()->where('is_sample', true)->count());
        $this->assertSame(0, $r->dishes()->where('price_cents', 0)->count());
        $this->assertTrue($r->trial_ends_at->equalTo(now()->addDays(14)));
        $this->assertSame('owner', $owner->restaurants()->first()->pivot->role);
        $this->assertSame(2, $r->openingHours()->count());
    }

    public function test_counter_restaurant_has_no_tables_and_minimal_template(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);

        $r = app(CreateRestaurant::class)->handle($owner, $this->data(['service_mode' => 'balcao', 'slug' => 'cafe-ze']));

        $this->assertSame(0, $r->tables()->count());
        $this->assertSame('minimal', $r->template->value);
        $this->assertSame(6, $r->dishes()->count());
    }

    public function test_subdomain_rules(): void
    {
        $this->seed(DemoRestaurantsSeeder::class);

        $this->assertSame('Use só letras, números e hífens (3 a 30).', Subdomain::problem('ab'));
        $this->assertSame('Use só letras, números e hífens (3 a 30).', Subdomain::problem('-taberna'));
        $this->assertSame('Use só letras, números e hífens (3 a 30).', Subdomain::problem('Taberna!'));
        $this->assertSame('Este endereço está reservado.', Subdomain::problem('www'));
        $this->assertSame('Este endereço já está ocupado.', Subdomain::problem('taberna'));
        $this->assertNull(Subdomain::problem('taberna', Restaurant::where('slug', 'taberna')->value('id')));
        $this->assertNull(Subdomain::problem('tasca-nova'));
        $this->assertSame('cafe-sao-joao', Subdomain::suggest('Café São João'));
    }

    public function test_panel_works_without_a_confirmed_email(): void
    {
        $this->seed(DemoRestaurantsSeeder::class);
        $user = User::factory()->unverified()->create();
        $user->restaurants()->attach(Restaurant::where('slug', 'taberna')->value('id'), ['role' => 'owner']);

        $this->actingAs($user)->get('/pedidos/sala')->assertOk();
    }
}
