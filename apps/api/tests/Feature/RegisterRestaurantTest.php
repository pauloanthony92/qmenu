<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoRestaurantsSeeder;
use App\Notifications\VerifyEmailPt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesInvitations;
use Tests\TestCase;

class RegisterRestaurantTest extends TestCase
{
    use CreatesInvitations, RefreshDatabase;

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
        $this->post('/register', ['convite' => $this->inviteToken('ze@tasca.pt'), 'name' => 'Zé', 'email' => 'ze@tasca.pt', 'password' => 'password', 'password_confirmation' => 'password'])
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

    public function test_existing_user_creates_a_second_restaurant(): void
    {
        $owner = User::factory()->create();
        $owner->restaurants()->attach(Restaurant::where('slug', 'taberna')->value('id'), ['role' => 'owner']);

        $this->actingAs($owner)->get('/registo/restaurante')->assertInertia(fn ($page) => $page->where('first', false));
        $this->actingAs($owner)->post('/registo/restaurante', $this->form())->assertRedirect('/primeiros-passos');

        $this->assertSame(2, $owner->restaurants()->count());
        $this->actingAs($owner)->get('/pedidos/sala')->assertInertia(fn ($page) => $page->where('restaurant.name', 'Tasca do Zé'));
    }

    public function test_demo_restaurants_are_published_and_have_no_trial(): void
    {
        $taberna = Restaurant::where('slug', 'taberna')->first();

        $this->assertNotNull($taberna->published_at);
        $this->assertNull($taberna->trial_ends_at);
    }

    public function test_confirmation_email_is_in_portuguese(): void
    {
        Notification::fake();

        $this->post('/register', ['convite' => $this->inviteToken('ze@tasca.pt'), 'name' => 'Zé', 'email' => 'ze@tasca.pt', 'password' => 'password', 'password_confirmation' => 'password']);

        $user = User::where('email', 'ze@tasca.pt')->first();
        Notification::assertSentTo($user, VerifyEmailPt::class, function (VerifyEmailPt $n) use ($user) {
            $mail = $n->toMail($user);

            return $mail->subject === 'Confirme o seu email na QMenu' && $mail->actionText === 'Confirmar email';
        });
    }
}
