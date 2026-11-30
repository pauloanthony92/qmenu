<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\TableSession;
use App\Models\User;
use App\Support\TableToken;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LiveOrdersPanelTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $taberna;

    protected function setUp(): void
    {
        parent::setUp();

        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null]);
        Storage::fake('public');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-29 20:30', 'Europe/Lisbon'));
        $this->seed(DemoRestaurantsSeeder::class);
        $this->taberna = Restaurant::where('slug', 'taberna')->first();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function member(string $role, ?Restaurant $restaurant = null): User
    {
        $user = User::factory()->create();
        $user->restaurants()->attach(($restaurant ?? $this->taberna)->id, ['role' => $role]);

        return $user;
    }

    private function placeOrder(string $table = '12'): Order
    {
        $t = $this->taberna->tables()->where('label', $table)->first();
        $id = $this->postJson('/api/public/v1/sites/taberna.qmenu.pt/orders', [
            'table' => ['label' => $table, 'token' => TableToken::for($t)],
            'items' => [['dish_id' => Dish::whereJsonContains('name->pt', 'Pastel de nata')->value('id'), 'quantity' => 2, 'note' => 'Com canela']],
        ])->assertCreated()->json('id');

        return Order::where('public_id', $id)->first();
    }

    public function test_people_outside_any_restaurant_team_cannot_see_live_orders(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/pedidos/sala')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page->component('restaurant/NoRestaurant'));
    }

    public function test_floor_shows_tables_with_their_state_and_totals(): void
    {
        $this->placeOrder('12');

        $this->actingAs($this->member('staff'))
            ->get('/pedidos/sala')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('orders/Floor')
                ->has('tables', 12)
                ->where('tables.11.label', '12')
                ->where('tables.11.state', 'in_progress')
                ->where('tables.11.total_cents', 360)
                ->where('tables.0.state', 'free')
                ->where('kpis.open_tables', 1)
                ->where('kpis.in_kitchen', 1)
                ->where('restaurant.name', 'Taberna do Largo'));
    }

    public function test_kitchen_sees_the_ticket_with_quantities_and_notes(): void
    {
        $order = $this->placeOrder();

        $this->actingAs($this->member('kitchen'))
            ->get('/pedidos/cozinha')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('orders/Kitchen')
                ->has('orders', 1)
                ->where('orders.0.id', $order->public_id)
                ->where('orders.0.table', '12')
                ->where('orders.0.items.0.quantity', 2)
                ->where('orders.0.items.0.note', 'Com canela'));
    }

    public function test_each_role_can_only_make_its_own_moves(): void
    {
        $order = $this->placeOrder();
        $kitchen = $this->member('kitchen');
        $staff = $this->member('staff');

        $this->actingAs($kitchen)->post("/pedidos/{$order->public_id}/estado", ['status' => 'preparing'])->assertRedirect();
        $this->actingAs($kitchen)->post("/pedidos/{$order->public_id}/estado", ['status' => 'ready'])->assertRedirect();
        // A cozinha não marca como servido; a sala sim.
        $this->actingAs($kitchen)->post("/pedidos/{$order->public_id}/estado", ['status' => 'served'])->assertForbidden();
        $this->actingAs($staff)->post("/pedidos/{$order->public_id}/estado", ['status' => 'served'])->assertRedirect();

        $this->assertSame(OrderStatus::Served, $order->fresh()->status);

        // Só dono ou gerente cancelam.
        $other = $this->placeOrder('3');
        $this->actingAs($staff)->post("/pedidos/{$other->public_id}/estado", ['status' => 'cancelled'])->assertForbidden();
        $this->actingAs($this->member('manager'))->post("/pedidos/{$other->public_id}/estado", ['status' => 'cancelled'])->assertRedirect();
        $this->assertSame(OrderStatus::Cancelled, $other->fresh()->status);
    }

    public function test_an_order_that_already_moved_returns_a_clear_message(): void
    {
        $order = $this->placeOrder();
        $order->moveTo(OrderStatus::Preparing);

        $this->actingAs($this->member('owner'))
            ->from('/pedidos/cozinha')
            ->post("/pedidos/{$order->public_id}/estado", ['status' => 'preparing'])
            ->assertRedirect('/pedidos/cozinha')
            ->assertSessionHas('error', "O pedido #{$order->number} já mudou de estado. A lista foi atualizada.");
    }

    public function test_restaurants_never_see_or_change_each_others_orders(): void
    {
        $order = $this->placeOrder();
        $auroraOwner = $this->member('owner', Restaurant::where('slug', 'aurora')->first());

        $this->actingAs($auroraOwner)->post("/pedidos/{$order->public_id}/estado", ['status' => 'preparing'])->assertNotFound();
        $this->actingAs($auroraOwner)->post("/pedidos/contas/{$order->session->public_id}/fechar")->assertNotFound();
        $this->actingAs($auroraOwner)->get('/pedidos/cozinha')->assertInertia(fn (Assert $page) => $page->has('orders', 0));
    }

    public function test_closing_the_bill_frees_the_table(): void
    {
        $order = $this->placeOrder();
        $owner = $this->member('owner');

        $this->actingAs($owner)->post("/pedidos/contas/{$order->session->public_id}/fechar")
            ->assertRedirect()
            ->assertSessionHas('success', 'Conta da mesa 12 fechada.');

        $this->assertNotNull(TableSession::first()->closed_at);
        $this->actingAs($owner)->get('/pedidos/sala')
            ->assertInertia(fn (Assert $page) => $page->where('tables.11.state', 'free')->where('kpis.open_tables', 0));

        // O próximo pedido da mesa abre uma conta nova.
        $this->assertNotSame($order->session->public_id, $this->placeOrder()->session->public_id);
    }

    public function test_the_kitchen_cannot_close_bills(): void
    {
        $order = $this->placeOrder();

        $this->actingAs($this->member('kitchen'))->post("/pedidos/contas/{$order->session->public_id}/fechar")->assertForbidden();
    }

    public function test_kitchen_only_shows_todays_service(): void
    {
        $this->taberna->openingHours()->delete();
        foreach (range(0, 6) as $day) {
            $this->taberna->openingHours()->create(['weekday' => $day, 'opens' => '00:00', 'closes' => '23:59']);
        }

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-29 23:50', 'Europe/Lisbon'));
        $yesterday = $this->placeOrder('3');
        $yesterday->update(['status' => OrderStatus::Ready]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 00:10', 'Europe/Lisbon'));
        $today = $this->placeOrder('5');
        $today->update(['status' => OrderStatus::Ready]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 00:20', 'Europe/Lisbon'));
        $user = $this->member('owner');

        $this->actingAs($user)->get('/pedidos/cozinha')
            ->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.id', $today->public_id));
        $this->actingAs($user)->get('/pedidos/sala')
            ->assertInertia(fn (Assert $page) => $page->has('ready', 1)->where('ready.0.id', $today->public_id));
    }

    public function test_switches_to_another_restaurant_of_the_team(): void
    {
        $aurora = Restaurant::where('slug', 'aurora')->first();
        $owner = $this->member('owner');
        $owner->restaurants()->attach($aurora->id, ['role' => 'owner']);

        $this->actingAs($owner)->get('/pedidos/sala')
            ->assertInertia(fn (Assert $page) => $page->where('restaurant.name', 'Taberna do Largo')->has('restaurants', 2));

        $this->actingAs($owner)->post("/restaurante/{$aurora->id}")
            ->assertRedirect('/pedidos/sala')
            ->assertSessionHas('success', 'A trabalhar em Pastelaria Aurora.');

        $this->actingAs($owner)->get('/pedidos/cozinha')
            ->assertInertia(fn (Assert $page) => $page->where('restaurant.name', 'Pastelaria Aurora')->where('service', 'balcao'));
    }

    public function test_cannot_switch_to_a_restaurant_outside_the_team(): void
    {
        $aurora = Restaurant::where('slug', 'aurora')->first();
        $owner = $this->member('owner');

        $this->actingAs($owner)->post("/restaurante/{$aurora->id}")->assertNotFound();

        $this->actingAs($owner)->get('/pedidos/sala')
            ->assertInertia(fn (Assert $page) => $page->where('restaurant.name', 'Taberna do Largo')->has('restaurants', 1));
    }
}
