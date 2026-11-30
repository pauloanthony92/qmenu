<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Events\TableClosed;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\TableSession;
use App\Support\TableToken;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Tarefas agendadas: pagamentos abandonados e contas saldadas que ficaram abertas. */
class HousekeepingTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $taberna;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null, 'qmenu.payments' => 'fake', 'qmenu.invoicing' => 'fake']);
        Storage::fake('public');
        $this->at('20:30');
        $this->seed(DemoRestaurantsSeeder::class);
        $this->taberna = Restaurant::where('slug', 'taberna')->first();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function at(string $time): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse("2026-11-29 {$time}", 'Europe/Lisbon'));
    }

    /** Mesa 12 com 2 pastéis de nata (3,60 €). */
    private function openSession(OrderStatus $status = OrderStatus::Served): TableSession
    {
        $table = $this->taberna->tables()->where('label', '12')->first();
        $id = $this->postJson('/api/public/v1/sites/taberna.qmenu.pt/orders', [
            'table' => ['label' => '12', 'token' => TableToken::for($table)],
            'items' => [['dish_id' => Dish::whereJsonContains('name->pt', 'Pastel de nata')->value('id'), 'quantity' => 2]],
        ])->assertCreated()->json('session_id');

        $session = TableSession::where('public_id', $id)->first();
        $session->orders()->update(['status' => $status, 'status_changed_at' => now()]);

        return $session;
    }

    private function payment(TableSession $session, string $status, int $cents): Payment
    {
        return Payment::create([
            'restaurant_id' => $session->restaurant_id,
            'table_session_id' => $session->id,
            'split_mode' => 'all',
            'amount_cents' => $cents,
            'method' => 'mbway',
            'status' => $status,
        ]);
    }

    public function test_pending_payments_expire_after_15_minutes(): void
    {
        $session = $this->openSession();
        $old = $this->payment($session, 'pending', 180);
        $this->at('20:44');
        $recent = $this->payment($session, 'pending', 180);

        $this->at('20:46');
        $this->artisan('qmenu:expirar-pagamentos')->expectsOutput('1 pagamentos expirados.')->assertSuccessful();

        $this->assertSame('cancelled', $old->fresh()->status);
        $this->assertSame('O pagamento não foi confirmado a tempo.', $old->fresh()->failure_reason);
        $this->assertSame('pending', $recent->fresh()->status);
    }

    public function test_settled_idle_sessions_close(): void
    {
        Event::fake([TableClosed::class]);
        $session = $this->openSession();
        $this->at('20:40');
        $this->payment($session, 'succeeded', 360);

        $this->at('21:09');
        $this->artisan('qmenu:fechar-contas')->expectsOutput('0 contas fechadas.');
        $this->assertNull($session->fresh()->closed_at);

        $this->at('21:11');
        $this->artisan('qmenu:fechar-contas')->expectsOutput('1 contas fechadas.')->assertSuccessful();
        $this->assertNotNull($session->fresh()->closed_at);
        Event::assertDispatched(TableClosed::class);
    }

    public function test_sessions_with_money_missing_never_close(): void
    {
        $session = $this->openSession();

        $this->at('22:40');
        $this->artisan('qmenu:fechar-contas')->assertSuccessful();

        $this->assertNull($session->fresh()->closed_at);
    }

    public function test_sessions_with_a_pending_payment_do_not_close(): void
    {
        $session = $this->openSession();
        $this->payment($session, 'succeeded', 260);
        $this->payment($session, 'pending', 100);

        $this->at('21:30');
        $this->artisan('qmenu:fechar-contas')->assertSuccessful();

        $this->assertNull($session->fresh()->closed_at);
    }

    public function test_sessions_with_orders_in_progress_do_not_close(): void
    {
        $session = $this->openSession(OrderStatus::Preparing);
        $this->payment($session, 'succeeded', 360);

        $this->at('22:00');
        $this->artisan('qmenu:fechar-contas')->assertSuccessful();

        $this->assertNull($session->fresh()->closed_at);
    }

    public function test_a_table_never_closes_with_an_order_still_to_serve(): void
    {
        $session = $this->openSession();
        $this->payment($session, 'succeeded', 360);

        // Simula um pedido novo a chegar logo depois de o comando ler os pedidos sem bloquear a conta
        // (o teste corre dentro de uma transação: nível 1 = fora do bloqueio do comando).
        $sneaked = false;
        Order::retrieved(function (Order $o) use ($session, &$sneaked) {
            if (! $sneaked && $o->table_session_id === $session->id && DB::transactionLevel() === 1) {
                $sneaked = true;
                $o->replicate()->fill(['status' => OrderStatus::Received, 'number' => 99, 'status_changed_at' => now()])->saveQuietly();
            }
        });

        $this->at('21:30');
        $this->artisan('qmenu:fechar-contas')->assertSuccessful();

        // Com a conta bloqueada, um pedido concorrente espera e vai para uma conta nova: nunca fica numa conta fechada.
        $this->assertSame(0, Order::whereIn('table_session_id', TableSession::whereNotNull('closed_at')->pluck('id'))
            ->whereNotIn('status', [OrderStatus::Served, OrderStatus::Cancelled])->count());
    }
}
