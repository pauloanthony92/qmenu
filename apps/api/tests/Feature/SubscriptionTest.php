<?php

namespace Tests\Feature;

use App\Actions\CreateRestaurant;
use App\Billing\FakeBillingGateway;
use App\Models\Restaurant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Restaurant $r;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null, 'qmenu.billing.driver' => 'fake', 'qmenu.invoicing' => 'fake']);
        Storage::fake('public');
        FakeBillingGateway::$checkouts = [];
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 10:00', 'Europe/Lisbon'));
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner);
        $this->r = app(CreateRestaurant::class)->handle($this->owner, [
            'name' => 'Tasca do Zé', 'service_mode' => 'mesa', 'slug' => 'tasca-do-ze', 'nif' => '503504564', 'locales' => ['pt'],
            'hours' => [['weekday' => 2, 'opens' => '12:00', 'closes' => '15:00']],
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function details(array $over = []): array
    {
        return $over + ['legal_name' => 'Zé & Filhos, Lda', 'nif' => '503504564', 'billing_address' => 'Rua Direita 1', 'billing_postcode' => '4000-001', 'billing_city' => 'Porto', 'billing_region' => 'continente'];
    }

    public function test_page_shows_state_price_and_trial_days(): void
    {
        $this->get('/mensalidade')->assertInertia(fn (Assert $page) => $page
            ->component('restaurant/Subscription')
            ->where('subscription.state', 'trial')
            ->where('subscription.trial_days_left', 14)
            ->where('subscription.price', ['net' => 2999, 'vat' => 690, 'total' => 3689])
            ->where('subscription.simulated', true));
    }

    public function test_billing_details_are_required_before_adding_a_card(): void
    {
        $this->post('/mensalidade/cartao')->assertSessionHasErrors(['legal_name' => 'Preencha os dados de faturação antes de adicionar o cartão.']);

        $this->put('/mensalidade/dados', $this->details(['billing_postcode' => '4000', 'nif' => '123456780']))
            ->assertSessionHasErrors(['billing_postcode' => 'Use o formato 1234-567.', 'nif' => 'Este NIF não é válido. Confirme os 9 dígitos.']);

        $this->put('/mensalidade/dados', $this->details())->assertSessionHas('success', 'Dados de faturação guardados.');
        $this->assertSame('Zé & Filhos, Lda', $this->r->fresh()->legal_name);
    }

    public function test_card_added_on_day_3_charges_only_after_the_trial(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00', 'Europe/Lisbon'));
        $this->put('/mensalidade/dados', $this->details());

        $this->post('/mensalidade/cartao')->assertRedirect('/mensalidade/voltar?simulado=1');

        $checkout = FakeBillingGateway::$checkouts[0];
        $this->assertSame($this->r->id, $checkout['restaurant_id']);
        $this->assertSame($this->r->fresh()->trial_ends_at->getTimestamp(), $checkout['trial_end']);
        $this->assertSame(23, $checkout['vat_rate']);
    }

    public function test_card_added_after_the_trial_charges_now(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-20 10:00', 'Europe/Lisbon'));
        $this->put('/mensalidade/dados', $this->details(['billing_region' => 'madeira']));

        $this->post('/mensalidade/cartao');

        $this->assertNull(FakeBillingGateway::$checkouts[0]['trial_end']);
        $this->assertSame(22, FakeBillingGateway::$checkouts[0]['vat_rate']);
    }

    public function test_simulated_return_activates_the_subscription(): void
    {
        $this->put('/mensalidade/dados', $this->details());
        $this->post('/mensalidade/cartao');

        $this->get('/mensalidade/voltar?simulado=1')->assertRedirect('/mensalidade')->assertSessionHas('success');

        $this->assertSame('active', $this->r->fresh()->subscription_status);
        // Sem aviso no topo: a mensalidade está em dia.
        $this->get('/mensalidade')->assertInertia(fn (Assert $page) => $page->where('subscription.state', 'active')->where('subscription.has_card', true)->where('billing', null));
        $this->get('/pedidos/sala')->assertInertia(fn (Assert $page) => $page->where('billing', null));
    }

    public function test_banner_appears_from_day_10(): void
    {
        $this->get('/pedidos/sala')->assertInertia(fn (Assert $page) => $page->where('billing', null));

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-11 10:00', 'Europe/Lisbon'));
        $this->get('/pedidos/sala')->assertInertia(fn (Assert $page) => $page->where('billing.state', 'trial')->where('billing.trial_days_left', 4));
    }

    public function test_only_the_owner_manages_the_subscription(): void
    {
        $staff = User::factory()->create();
        $staff->restaurants()->attach($this->r->id, ['role' => 'manager']);

        // Vê o estado (o painel tra-lo aqui quando está suspenso), mas só o dono age.
        $this->actingAs($staff)->get('/mensalidade')->assertOk()->assertInertia(fn (Assert $page) => $page->where('can_manage', false));
        $this->actingAs($staff)->post('/mensalidade/cartao')->assertForbidden();
        $this->actingAs($staff)->put('/mensalidade/dados', [])->assertForbidden();
    }
}
