<?php

namespace Tests\Feature;

use App\Events\PaymentUpdated;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\TableSession;
use App\Models\User;
use App\Support\TableToken;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** O cliente avisa que vai pagar fora da app (dinheiro ou terminal); a Sala confirma que recebeu. */
class OutsidePaymentRequestTest extends TestCase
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

    private function openTable(): TableSession
    {
        $t = $this->taberna->tables()->where('label', '12')->first();
        $id = $this->postJson('/api/public/v1/sites/taberna.qmenu.pt/orders', [
            'table' => ['label' => '12', 'token' => TableToken::for($t)],
            'items' => [['dish_id' => Dish::whereJsonContains('name->pt', 'Pastel de nata')->value('id'), 'quantity' => 4]],
        ])->assertCreated()->json('id');

        return Order::where('public_id', $id)->first()->session;
    }

    private function askOutside(TableSession $s, array $body = [])
    {
        return $this->postJson("/api/public/v1/table-sessions/{$s->public_id}/outside", $body + ['mode' => 'all', 'method' => 'cash']);
    }

    public function test_customer_asks_to_pay_in_cash_and_the_floor_sees_it(): void
    {
        $s = $this->openTable();
        Event::fake([PaymentUpdated::class]);

        $id = $this->askOutside($s)->assertCreated()->assertJsonPath('status', 'awaiting_staff')->json('id');
        $p = Payment::where('public_id', $id)->sole();
        $this->assertSame('cash', $p->method);
        $this->assertSame($s->orders->sum('total_cents'), $p->amount_cents);
        Event::assertDispatched(PaymentUpdated::class);

        // A parte fica reservada: outra pessoa não paga o mesmo.
        $this->askOutside($s, ['method' => 'terminal'])->assertStatus(422)->assertJsonPath('errors.mode.0', 'Outra pessoa está a pagar o que falta. Aguarde um momento.');

        $this->actingAs($this->member())->get('/pedidos/sala')->assertInertia(fn (Assert $page) => $page
            ->has('payment_requests', 1)
            ->where('payment_requests.0.table', '12')
            ->where('payment_requests.0.method', 'cash')
            ->where('payment_requests.0.amount_cents', $p->amount_cents));
    }

    public function test_the_floor_confirms_and_the_table_is_paid(): void
    {
        $s = $this->openTable();
        $id = $this->askOutside($s)->json('id');
        $p = Payment::where('public_id', $id)->sole();
        $staff = $this->member();

        $this->actingAs($staff)->post("/pedidos/pagamentos/{$p->public_id}/recebido")->assertSessionHas('success');

        $p->refresh();
        $this->assertSame('succeeded', $p->status);
        $this->assertSame($staff->id, $p->recorded_by);
        $this->assertSame('not_requested', $p->invoice_status);
        $this->assertNotNull($s->fresh()->closed_at);
        $this->getJson("/api/public/v1/payments/{$p->public_id}")->assertJsonPath('status', 'succeeded');
    }

    public function test_the_floor_says_not_received_and_the_customer_sees_why(): void
    {
        $s = $this->openTable();
        $id = $this->askOutside($s)->json('id');

        $this->actingAs($this->member())->post("/pedidos/pagamentos/{$id}/nao-recebido")->assertSessionHas('success');

        $this->getJson("/api/public/v1/payments/{$id}")
            ->assertJsonPath('status', 'cancelled')
            ->assertJsonPath('failure_reason', 'O empregado não confirmou o pagamento. Fale com ele à mesa.');
        $this->assertNull($s->fresh()->closed_at);
        $this->askOutside($s)->assertCreated(); // a parte volta a estar livre
    }

    public function test_refused_when_the_restaurant_has_no_pay_the_waiter_option_kitchen_and_other_restaurants(): void
    {
        $s = $this->openTable();
        $id = $this->askOutside($s)->json('id');

        $this->actingAs($this->member('kitchen'))->post("/pedidos/pagamentos/{$id}/recebido")->assertForbidden();

        $aurora = Restaurant::where('slug', 'aurora')->first();
        $outsider = User::factory()->create();
        $outsider->restaurants()->attach($aurora->id, ['role' => 'owner']);
        $this->actingAs($outsider)->post("/pedidos/pagamentos/{$id}/recebido")->assertNotFound();
        $this->assertSame('awaiting_staff', Payment::where('public_id', $id)->value('status'));

        $this->taberna->update(['payment_methods' => ['mbway', 'card']]);
        $this->actingAs($this->member())->post("/pedidos/pagamentos/{$id}/nao-recebido");
        $this->askOutside($s)->assertStatus(422)->assertJsonPath('errors.method.0', 'Este restaurante não aceita pagar ao empregado pela app. Chame o empregado.');
        $this->askOutside($s, ['method' => 'cheque'])->assertStatus(422);
    }
}
