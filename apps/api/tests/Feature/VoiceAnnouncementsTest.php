<?php

namespace Tests\Feature;

use App\Events\OrderStatusChanged;
use App\Events\PaymentUpdated;
use App\Events\ReservationChanged;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Restaurant;
use App\Support\TableToken;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Os avisos em tempo real levam o que o painel precisa de dizer em voz alta: mesa, pratos, pessoas. */
class VoiceAnnouncementsTest extends TestCase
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

    private function order(): Order
    {
        $t = $this->taberna->tables()->where('label', '7')->first();
        $id = $this->postJson('/api/public/v1/sites/taberna.qmenu.pt/orders', [
            'table' => ['label' => '7', 'token' => TableToken::for($t)],
            'items' => [['dish_id' => Dish::whereJsonContains('name->pt', 'Pastel de nata')->value('id'), 'quantity' => 2]],
        ])->assertCreated()->json('id');

        return Order::where('public_id', $id)->first();
    }

    public function test_order_status_change_carries_table_and_dishes(): void
    {
        $data = (new OrderStatusChanged($this->order()))->broadcastWith();

        $this->assertSame('7', $data['table']);
        $this->assertSame('local', $data['kind']);
        $this->assertNull($data['pickup_name']);
        $this->assertSame([['name' => 'Pastel de nata', 'quantity' => 2]], $data['items']);
    }

    public function test_payment_carries_the_table(): void
    {
        $order = $this->order();
        $payment = new Payment(['status' => 'awaiting_staff']);
        $payment->public_id = 'x';
        $payment->setRelation('session', $order->session);

        $this->assertSame('7', (new PaymentUpdated($payment))->broadcastWith()['table']);
    }

    public function test_reservation_carries_party_size(): void
    {
        $r = new Reservation(['party_size' => 4, 'status' => 'pending']);
        $r->public_id = 'x';

        $this->assertSame(4, (new ReservationChanged($r))->broadcastWith()['party_size']);
    }
}
