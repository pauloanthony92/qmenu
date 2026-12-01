<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RegisterRestaurantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null]);
        Storage::fake('public');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 10:00', 'Europe/Lisbon'));
        $this->seed(DemoRestaurantsSeeder::class);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function form(array $over = []): array
    {
        return $over + [
            'name' => 'Tasca do Zé',
            'service_mode' => 'mesa',
            'slug' => 'tasca-do-ze',
            'address' => 'Rua Direita 1, Porto',
            'phone' => '220000000',
            'nif' => '503504564',
            'locales' => ['pt', 'en'],
            'hours' => [['weekday' => 5, 'opens' => '19:00', 'closes' => '23:00']],
        ];
    }

    public function test_registering_leads_to_the_restaurant_step(): void
    {
        $this->post('/register', ['name' => 'Zé', 'email' => 'ze@tasca.pt', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertRedirect('/registo/restaurante');
    }

    public function test_submitting_the_restaurant_creates_it_and_opens_first_steps(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/registo/restaurante', $this->form())->assertRedirect('/primeiros-passos');

        $r = Restaurant::where('slug', 'tasca-do-ze')->first();
        $this->assertNotNull($r);
        $this->assertSame($r->id, $user->restaurants()->first()->id);
    }

    public function test_invalid_data_is_explained(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/registo/restaurante', $this->form(['nif' => '123456780']))
            ->assertSessionHasErrors(['nif' => 'Este NIF não é válido. Confirme os 9 dígitos.']);
        $this->actingAs($user)->post('/registo/restaurante', $this->form(['hours' => []]))
            ->assertSessionHasErrors(['hours' => 'Indique pelo menos um período de abertura.']);
        $this->actingAs($user)->post('/registo/restaurante', $this->form(['hours' => [['weekday' => 1, 'opens' => '12:00', 'closes' => '12:00']]]))
            ->assertSessionHasErrors('hours.0.closes');
        $this->actingAs($user)->post('/registo/restaurante', $this->form(['slug' => 'www']))
            ->assertSessionHasErrors(['slug' => 'Este endereço está reservado.']);

        $this->assertSame(0, Restaurant::where('name', 'Tasca do Zé')->count());
    }

    public function test_taken_subdomain_is_refused_even_if_checked_free_before(): void
    {
        $this->actingAs(User::factory()->create())->post('/registo/restaurante', $this->form())->assertRedirect('/primeiros-passos');

        $this->actingAs(User::factory()->create())->post('/registo/restaurante', $this->form())
            ->assertSessionHasErrors(['slug' => 'Este endereço já está ocupado.']);
    }

    public function test_address_check_endpoint(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/registo/endereco?slug=taberna')->assertOk()->assertJson(['ok' => false, 'message' => 'Este endereço já está ocupado.']);
        $this->actingAs($user)->getJson('/registo/endereco?slug=tasca-nova')->assertJson(['ok' => true, 'message' => null]);
        $this->actingAs($user)->getJson('/registo/endereco?name=Café São João')->assertJson(['suggestion' => 'cafe-sao-joao']);
    }

    public function test_guests_cannot_create_restaurants(): void
    {
        $this->post('/registo/restaurante', $this->form())->assertRedirect('/login');
    }
}
