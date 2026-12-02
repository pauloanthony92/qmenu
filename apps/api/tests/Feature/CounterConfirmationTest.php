<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\TableToken;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Sala → Balcão → Cozinha: com a opção ligada, o balcão confirma cada pedido antes de a cozinha o ver. */
class CounterConfirmationTest extends TestCase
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

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $user->restaurants()->attach($this->taberna->id, ['role' => $role]);

        return $user;
    }

    private function placeOrder(string $table = '12'): Order
    {
        $t = $this->taberna->tables()->where('label', $table)->first();
        $id = $this->postJson('/api/public/v1/sites/taberna.qmenu.pt/orders', [
            'table' => ['label' => $table, 'token' => TableToken::for($t)],
            'items' => [['dish_id' => Dish::whereJsonContains('name->pt', 'Pastel de nata')->value('id'), 'quantity' => 2]],
        ])->assertCreated()->json('id');

        return Order::where('public_id', $id)->first();
    }

    public function test_without_the_option_orders_go_straight_to_the_kitchen(): void
    {
        $this->taberna->update(['confirm_orders' => false]);

        $this->assertSame(OrderStatus::Received, $this->placeOrder()->status);
    }

    public function test_with_the_option_the_counter_confirms_before_the_kitchen_sees_it(): void
    {
        $this->taberna->update(['confirm_orders' => true]);
        $order = $this->placeOrder();
        $this->assertSame(OrderStatus::Pending, $order->status);

        $staff = $this->member('staff');
        $this->actingAs($staff)->get('/pedidos/balcao')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('orders/Counter')
            ->where('enabled', true)
            ->has('pending', 1)
            ->where('pending.0.id', $order->public_id)
            ->where('pending_orders', 1));

        // A cozinha ainda não o vê, e a conta da mesa ainda não o conta.
        $this->actingAs($this->member('kitchen'))->get('/pedidos/cozinha')->assertInertia(fn (Assert $p) => $p->has('orders', 0));
        $this->getJson("/api/public/v1/table-sessions/{$order->session->public_id}")->assertJsonPath('total_cents', 0);

        Event::fake([OrderStatusChanged::class]);
        $this->actingAs($staff)->post("/pedidos/{$order->public_id}/aceitar")->assertRedirect();
        $this->assertSame(OrderStatus::Received, $order->fresh()->status);
        Event::assertDispatched(OrderStatusChanged::class);
        $this->getJson("/api/public/v1/table-sessions/{$order->session->public_id}")->assertJsonPath('total_cents', $order->total_cents);
    }

    public function test_refusing_needs_a_reason_and_the_customer_sees_it(): void
    {
        $this->taberna->update(['confirm_orders' => true]);
        $order = $this->placeOrder();
        $staff = $this->member('staff');

        $this->actingAs($staff)->post("/pedidos/{$order->public_id}/recusar", ['reason' => ''])->assertSessionHasErrors(['reason' => 'Indique o motivo para o cliente.']);
        $this->actingAs($staff)->post("/pedidos/{$order->public_id}/recusar", ['reason' => 'Prato esgotado'])->assertRedirect();

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->getJson("/api/public/v1/orders/{$order->public_id}")
            ->assertJsonPath('status', 'cancelled')
            ->assertJsonPath('rejection_reason', 'Prato esgotado');
    }

    public function test_kitchen_cannot_confirm_and_only_owner_or_manager_switch_the_option(): void
    {
        $this->taberna->update(['confirm_orders' => true]);
        $order = $this->placeOrder();

        $this->actingAs($this->member('kitchen'))->post("/pedidos/{$order->public_id}/aceitar")->assertForbidden();
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);

        $this->actingAs($this->member('staff'))->post('/pedidos/balcao/confirmar', ['enabled' => false])->assertForbidden();
        $this->actingAs($this->member('manager'))->post('/pedidos/balcao/confirmar', ['enabled' => false])->assertRedirect();
        $this->assertFalse($this->taberna->fresh()->confirm_orders);
    }

    public function test_an_order_already_accepted_cannot_be_accepted_or_refused_again(): void
    {
        $this->taberna->update(['confirm_orders' => true]);
        $order = $this->placeOrder();
        $staff = $this->member('staff');
        $this->actingAs($staff)->post("/pedidos/{$order->public_id}/aceitar");

        $this->actingAs($staff)->post("/pedidos/{$order->public_id}/recusar", ['reason' => 'x'])->assertSessionHas('error');
        $this->assertSame(OrderStatus::Received, $order->fresh()->status);
    }
}
