<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\Restaurant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Encomendas para levantar (pagas ao levantar ou online) e pedidos de reserva de mesa. */
class TakeawayAndReservationsTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $taberna;

    private const SITE = '/api/public/v1/sites/taberna.qmenu.pt';

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null, 'qmenu.payments' => 'fake', 'qmenu.invoicing' => 'fake']);
        Storage::fake('public');
        // Domingo, 20:30: a Taberna está aberta das 19:00 às 23:00.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-29 20:30', 'Europe/Lisbon'));
        $this->seed(DemoRestaurantsSeeder::class);
        $this->taberna = Restaurant::where('slug', 'taberna')->first();
        $this->taberna->update(['takeaway_enabled' => true, 'reservations_enabled' => true, 'confirm_orders' => false]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function owner(): User
    {
        $user = User::factory()->create();
        $user->restaurants()->attach($this->taberna->id, ['role' => 'owner']);

        return $user;
    }

    private function items(): array
    {
        return [['dish_id' => Dish::whereJsonContains('name->pt', 'Pastel de nata')->value('id'), 'quantity' => 2]];
    }

    private function takeaway(array $pickup = [])
    {
        return $this->postJson(self::SITE.'/orders', [
            'items' => $this->items(),
            'pickup' => array_merge(['name' => 'Ana Silva', 'phone' => '912 345 678', 'at' => '2026-11-29T21:00:00+00:00'], $pickup),
        ]);
    }

    public function test_pickup_slots_start_after_the_preparation_time_and_stop_before_closing(): void
    {
        $slots = $this->getJson(self::SITE.'/slots')->assertOk()->json('slots');

        $this->assertSame('2026-11-29T21:00:00+00:00', $slots[0]); // 20:30 + 20 min → 21:00
        $this->assertSame('2026-11-29T22:45:00+00:00', end($slots)); // fecha às 23:00
        $this->assertCount(8, $slots);

        $this->taberna->update(['takeaway_enabled' => false]);
        $this->assertSame([], $this->getJson(self::SITE.'/slots')->json('slots'));
    }

    public function test_a_takeaway_order_paid_on_pickup_goes_straight_to_the_kitchen(): void
    {
        $res = $this->takeaway()->assertCreated()
            ->assertJsonPath('kind', 'takeaway')
            ->assertJsonPath('pickup.name', 'Ana Silva')
            ->assertJsonPath('pickup.pay_online', false)
            ->assertJsonPath('status', 'received');

        $order = Order::where('public_id', $res->json('id'))->first();
        $this->assertNull($order->table_id);
        $this->assertSame('+351912345678', $order->customer_phone);

        // Aparece na Cozinha e na página Encomendas, com a hora de levantamento.
        $owner = $this->owner();
        $this->actingAs($owner)->get('/pedidos/cozinha')->assertInertia(fn (Assert $p) => $p
            ->where('orders.0.pickup.time', '21:00')
            ->where('orders.0.pickup.name', 'Ana Silva'));
        $this->actingAs($owner)->get('/encomendas')->assertInertia(fn (Assert $p) => $p
            ->component('bookings/Takeaway')
            ->has('orders', 1)
            ->where('orders.0.pickup_time', '21:00')
            ->where('orders.0.paid', false));
    }

    public function test_takeaway_orders_can_be_placed_before_opening_but_only_for_a_valid_time(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-29 10:00', 'Europe/Lisbon'));

        $this->takeaway(['at' => '2026-11-29T12:00:00+00:00'])->assertCreated();
        $this->takeaway(['at' => '2026-11-29T16:00:00+00:00'])->assertUnprocessable()->assertJsonValidationErrors('pickup.at'); // fechado
        $this->takeaway(['at' => '2026-11-29T12:07:00+00:00'])->assertUnprocessable()->assertJsonValidationErrors('pickup.at'); // fora dos 15 min
        $this->takeaway(['phone' => '12'])->assertUnprocessable()->assertJsonValidationErrors('pickup.phone');
        $this->takeaway(['name' => ''])->assertUnprocessable()->assertJsonValidationErrors('pickup.name');

        $this->taberna->update(['takeaway_enabled' => false]);
        $this->takeaway(['at' => '2026-11-29T12:00:00+00:00'])->assertUnprocessable()->assertJsonValidationErrors('ordering');
    }

    public function test_an_online_takeaway_only_reaches_the_kitchen_after_payment_and_gets_an_invoice(): void
    {
        $this->taberna->update(['takeaway_payment' => 'online']);

        $id = $this->takeaway()->assertCreated()
            ->assertJsonPath('status', 'awaiting_payment')
            ->assertJsonPath('pickup.pay_online', true)
            ->json('id');

        $owner = $this->owner();
        $this->actingAs($owner)->get('/pedidos/cozinha')->assertInertia(fn (Assert $p) => $p->has('orders', 0));

        $payment = $this->postJson("/api/public/v1/orders/{$id}/payments", ['method' => 'mbway', 'nif' => null])
            ->assertCreated()
            ->assertJsonPath('amount_cents', Order::where('public_id', $id)->value('total_cents'))
            ->json('id');
        $this->postJson("/api/public/v1/payments/{$payment}/simulate", ['result' => 'succeeded'])->assertOk()
            ->assertJsonPath('status', 'succeeded')
            ->assertJsonPath('order_id', $id);

        $order = Order::where('public_id', $id)->first();
        $this->assertSame(OrderStatus::Received, $order->status);
        $this->assertSame('issued', $order->payments()->first()->invoice_status);
        $this->getJson("/api/public/v1/orders/{$id}")->assertJsonPath('pickup.paid', true);
        $this->actingAs($owner)->get('/pedidos/cozinha')->assertInertia(fn (Assert $p) => $p->has('orders', 1));

        // Já paga: não se paga duas vezes.
        $this->postJson("/api/public/v1/orders/{$id}/payments", ['method' => 'mbway'])->assertUnprocessable();
    }

    public function test_online_payment_is_refused_without_stripe(): void
    {
        config(['qmenu.payments' => 'stripe']);
        $this->actingAs($this->owner())->put('/encomendas', ['enabled' => true, 'payment' => 'online', 'lead_minutes' => 20])
            ->assertSessionHasErrors('payment');

        // Mesmo com "online" guardado, sem Stripe a encomenda paga-se ao levantar.
        $this->taberna->update(['takeaway_payment' => 'online']);
        $this->takeaway()->assertCreated()->assertJsonPath('pickup.pay_online', false);
    }

    public function test_the_site_says_whether_takeaway_and_reservations_are_on(): void
    {
        $this->getJson(self::SITE)->assertOk()
            ->assertJsonPath('takeaway.enabled', true)
            ->assertJsonPath('takeaway.lead_minutes', 20)
            ->assertJsonPath('reservations.enabled', true)
            ->assertJsonPath('reservations.max_party', 8);
    }

    public function test_reservation_slots_are_every_half_hour_within_opening_hours(): void
    {
        // Segunda fecha; domingo seguinte tem almoço e jantar.
        $this->assertSame([], $this->getJson(self::SITE.'/slots?date=2026-11-30')->json('slots'));
        $slots = $this->getJson(self::SITE.'/slots?date=2026-12-06')->json('slots');
        $this->assertSame('2026-12-06T12:00:00+00:00', $slots[0]);
        $this->assertContains('2026-12-06T14:00:00+00:00', $slots);
        $this->assertNotContains('2026-12-06T14:30:00+00:00', $slots); // 1 hora antes de fechar
        $this->assertContains('2026-12-06T22:00:00+00:00', $slots);

        // Hoje, só a partir de daqui a 1 hora.
        $today = $this->getJson(self::SITE.'/slots?date=2026-11-29')->json('slots');
        $this->assertSame('2026-11-29T21:30:00+00:00', $today[0]);
        $this->assertSame([], $this->getJson(self::SITE.'/slots?date=2027-06-01')->json('slots')); // mais de 60 dias
    }

    public function test_a_customer_requests_a_table_and_the_restaurant_accepts_it(): void
    {
        $res = $this->postJson(self::SITE.'/reservations', [
            'name' => 'Rui Costa', 'phone' => '913 000 111', 'party_size' => 4,
            'date' => '2026-12-06', 'time' => '20:00', 'note' => 'Aniversário',
        ])->assertCreated()->assertJsonPath('status', 'pending')->assertJsonPath('time', '20:00');
        $id = $res->json('id');

        // O mesmo pedido outra vez (duplo toque) não cria outra reserva.
        $this->postJson(self::SITE.'/reservations', [
            'name' => 'Rui Costa', 'phone' => '913000111', 'party_size' => 4, 'date' => '2026-12-06', 'time' => '20:00',
        ])->assertOk()->assertJsonPath('id', $id);
        $this->assertSame(1, Reservation::count());

        $owner = $this->owner();
        $this->actingAs($owner)->get('/reservas')->assertInertia(fn (Assert $p) => $p
            ->component('bookings/Reservations')
            ->where('pending_reservations', 1)
            ->where('reservations.0.status', 'pending')
            ->where('reservations.0.party_size', 4));

        $this->actingAs($owner)->post("/reservas/{$id}/aceitar")->assertRedirect();
        $this->getJson("/api/public/v1/reservations/{$id}")->assertJsonPath('status', 'confirmed')->assertJsonPath('can_cancel', true);

        // O cliente cancela.
        $this->postJson("/api/public/v1/reservations/{$id}/cancel")->assertOk()->assertJsonPath('status', 'cancelled');
    }

    public function test_a_declined_reservation_shows_the_reason_to_the_customer(): void
    {
        $id = $this->postJson(self::SITE.'/reservations', ['name' => 'Rui', 'phone' => '913000111', 'party_size' => 2, 'date' => '2026-12-06', 'time' => '13:00'])
            ->assertCreated()->json('id');

        $this->actingAs($this->owner())->post("/reservas/{$id}/recusar", ['reason' => 'Estamos cheios'])->assertRedirect();
        $this->getJson("/api/public/v1/reservations/{$id}")
            ->assertJsonPath('status', 'declined')
            ->assertJsonPath('decline_reason', 'Estamos cheios')
            ->assertJsonPath('can_cancel', false);
    }

    public function test_reservations_reject_closed_times_big_groups_and_disabled_restaurants(): void
    {
        $base = ['name' => 'Rui', 'phone' => '913000111', 'party_size' => 2, 'date' => '2026-12-06'];
        $this->postJson(self::SITE.'/reservations', $base + ['time' => '17:00'])->assertUnprocessable()->assertJsonValidationErrors('time');
        $this->postJson(self::SITE.'/reservations', ['party_size' => 9, 'time' => '20:00'] + $base)->assertUnprocessable()->assertJsonValidationErrors('party_size');
        $this->postJson(self::SITE.'/reservations', ['phone' => 'abc', 'time' => '20:00'] + $base)->assertUnprocessable()->assertJsonValidationErrors('phone');

        $this->taberna->update(['reservations_enabled' => false]);
        $this->postJson(self::SITE.'/reservations', $base + ['time' => '20:00'])->assertUnprocessable()->assertJsonValidationErrors('reservation');
    }

    public function test_only_owner_or_manager_change_the_rules_and_kitchen_cannot_answer(): void
    {
        $kitchen = User::factory()->create();
        $kitchen->restaurants()->attach($this->taberna->id, ['role' => 'kitchen']);
        $this->actingAs($kitchen)->put('/reservas', ['enabled' => false, 'max_party' => 6])->assertForbidden();

        $id = $this->postJson(self::SITE.'/reservations', ['name' => 'Rui', 'phone' => '913000111', 'party_size' => 2, 'date' => '2026-12-06', 'time' => '13:00'])->json('id');
        $this->actingAs($kitchen)->post("/reservas/{$id}/aceitar")->assertForbidden();

        $this->actingAs($this->owner())->put('/reservas', ['enabled' => true, 'max_party' => 6])->assertRedirect();
        $this->assertSame(6, $this->taberna->fresh()->reservation_max_party);
    }

    public function test_the_app_icon_is_a_square_png(): void
    {
        $png = $this->get(self::SITE.'/icon/192')->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();
        [$w, $h] = getimagesizefromstring($png);
        $this->assertSame([192, 192], [$w, $h]);
        $this->get(self::SITE.'/icon/100')->assertNotFound();
    }
}
