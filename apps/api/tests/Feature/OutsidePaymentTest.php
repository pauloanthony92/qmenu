<?php

namespace Tests\Feature;

use App\Events\PaymentUpdated;
use App\Events\TableClosed;
use App\Jobs\IssueInvoice;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\TableToken;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** "Pago fora da app": a Sala regista um pagamento em dinheiro ou no terminal (sem fatura da QMenu). */
class OutsidePaymentTest extends TestCase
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

    private function member(string $role = 'staff'): User
    {
        $user = User::factory()->create();
        $user->restaurants()->attach($this->taberna->id, ['role' => $role]);

        return $user;
    }

    private function order(string $table = '12'): Order
    {
        $t = $this->taberna->tables()->where('label', $table)->first();
        $id = $this->postJson('/api/public/v1/sites/taberna.qmenu.pt/orders', [
            'table' => ['label' => $table, 'token' => TableToken::for($t)],
            'items' => [['dish_id' => Dish::whereJsonContains('name->pt', 'Pastel de nata')->value('id'), 'quantity' => 4]],
        ])->assertCreated()->json('id');

        return Order::where('public_id', $id)->first();
    }

    public function test_paying_everything_outside_records_it_and_frees_the_table(): void
    {
        $order = $this->order();
        $session = $order->session;
        Event::fake([PaymentUpdated::class, TableClosed::class]);
        Queue::fake();

        $staff = $this->member();
        $this->actingAs($staff)->get('/pedidos/sala')->assertInertia(fn (Assert $p) => $p
            ->where('tables', fn ($tables) => collect($tables)->firstWhere('label', '12')['remaining_cents'] === $order->total_cents));

        $this->actingAs($staff)->post("/pedidos/contas/{$session->public_id}/pago-fora", ['method' => 'cash'])
            ->assertSessionHas('success', 'Mesa 12: pagamento de '.number_format($order->total_cents / 100, 2, ',', ' ').' € registado. Conta paga.');

        $p = Payment::sole();
        $this->assertSame('outside', $p->split_mode);
        $this->assertSame('cash', $p->method);
        $this->assertSame('succeeded', $p->status);
        $this->assertSame($order->total_cents, $p->amount_cents);
        $this->assertSame('not_requested', $p->invoice_status);
        $this->assertSame($staff->id, $p->recorded_by);
        $this->assertNotNull($session->fresh()->closed_at);
        Event::assertDispatched(TableClosed::class);
        Event::assertDispatched(PaymentUpdated::class);
        Queue::assertNotPushed(IssueInvoice::class);
    }

    public function test_paying_a_part_keeps_the_table_open_and_never_more_than_what_is_missing(): void
    {
        $order = $this->order();
        $session = $order->session;
        $staff = $this->member();

        $this->actingAs($staff)->post("/pedidos/contas/{$session->public_id}/pago-fora", ['method' => 'terminal', 'amount_cents' => 500])->assertSessionHas('success');
        $this->assertNull($session->fresh()->closed_at);
        $this->getJson("/api/public/v1/table-sessions/{$session->public_id}/bill")->assertJsonPath('remaining_cents', $order->total_cents - 500);

        $this->actingAs($staff)->post("/pedidos/contas/{$session->public_id}/pago-fora", ['method' => 'cash', 'amount_cents' => $order->total_cents])
            ->assertSessionHasErrors('amount_cents');
        $this->actingAs($staff)->post("/pedidos/contas/{$session->public_id}/pago-fora", ['method' => 'cheque'])->assertSessionHasErrors('method');
        $this->assertSame(1, Payment::count());
    }

    public function test_kitchen_and_other_restaurants_cannot_and_closed_tables_are_refused(): void
    {
        $session = $this->order()->session;

        $this->actingAs($this->member('kitchen'))->post("/pedidos/contas/{$session->public_id}/pago-fora", ['method' => 'cash'])->assertForbidden();

        $aurora = Restaurant::where('slug', 'aurora')->first();
        $outsider = User::factory()->create();
        $outsider->restaurants()->attach($aurora->id, ['role' => 'owner']);
        $this->actingAs($outsider)->post("/pedidos/contas/{$session->public_id}/pago-fora", ['method' => 'cash'])->assertNotFound();

        $session->update(['closed_at' => now()]);
        $this->actingAs($this->member())->post("/pedidos/contas/{$session->public_id}/pago-fora", ['method' => 'cash'])->assertSessionHas('error');
        $this->assertSame(0, Payment::count());
    }
}
