<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use App\Support\Bill;
use App\Support\OpeningStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResetDemoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null, 'qmenu.payments' => 'fake', 'qmenu.invoicing' => 'fake']);
        Storage::fake('public');
        // Segunda-feira às 03:00: a Taberna normal estaria fechada.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 03:00', 'Europe/Lisbon'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function tableOrder(Restaurant $r, string $label): ?Order
    {
        return Order::where('table_id', Table::where('restaurant_id', $r->id)->where('label', $label)->value('id'))->latest('id')->first();
    }

    public function test_refuses_outside_demo_mode(): void
    {
        config(['qmenu.payments' => 'stripe']);

        $this->artisan('qmenu:demo')
            ->expectsOutput('O modo de demonstração só corre com pagamentos e faturas simulados.')
            ->assertExitCode(1);

        $this->assertSame(0, Restaurant::count());
    }

    public function test_builds_the_presentation_state(): void
    {
        $this->artisan('qmenu:demo')->expectsOutputToContain('Painel: ')->expectsOutputToContain('Mesa 7: ')
            ->expectsOutputToContain('Dia de serviço: 2026-11-30')->assertSuccessful();

        $taberna = Restaurant::where('slug', 'taberna')->first();
        $aurora = Restaurant::where('slug', 'aurora')->first();
        $this->assertTrue(app(OpeningStatus::class)->for($taberna->load('openingHours'))['is_open']);
        $this->assertSame(12, $taberna->tables()->where('is_active', true)->count());

        $this->assertSame(OrderStatus::Preparing, $this->tableOrder($taberna, '3')->status);
        $this->assertSame(OrderStatus::Ready, $this->tableOrder($taberna, '5')->status);

        $nine = $this->tableOrder($taberna, '9');
        $this->assertSame(OrderStatus::Served, $nine->status);
        $this->assertNull($nine->session->closed_at);
        $this->assertGreaterThan(0, (new Bill($nine->session))->remainingCents());

        $twelve = $this->tableOrder($taberna, '12');
        $this->assertNotNull($twelve->session->closed_at);
        $payment = $twelve->session->payments()->first();
        $this->assertSame('succeeded', $payment->status);
        $this->assertSame('issued', $payment->invoice_status);

        $this->assertSame(OrderStatus::Preparing, Order::where('restaurant_id', $aurora->id)->first()->status);

        $demo = User::where('email', 'demo@qmenu.pt')->first();
        $this->assertTrue(Hash::check('qmenu-demo', $demo->password));
        $this->assertEqualsCanonicalizing(['owner', 'owner'], $demo->restaurants->pluck('pivot.role')->all());
        $kitchen = User::where('email', 'cozinha@qmenu.pt')->first();
        $this->assertSame('kitchen', $kitchen->restaurants()->where('restaurants.id', $taberna->id)->first()->pivot->role);
    }

    public function test_running_twice_gives_the_same_state(): void
    {
        $counts = fn () => [Restaurant::count(), Table::count(), Order::count(), TableSession::count(), Payment::count(), User::count()];

        $this->artisan('qmenu:demo')->assertSuccessful();
        $first = $counts();
        $this->artisan('qmenu:demo')->assertSuccessful();

        $this->assertSame($first, $counts());
    }

    public function test_demo_restaurants_never_close_not_even_at_midnight(): void
    {
        $this->artisan('qmenu:demo')->assertSuccessful();
        $taberna = Restaurant::where('slug', 'taberna')->with('openingHours')->first();

        foreach (['2026-11-30 23:59:30', '2026-12-01 00:00:00', '2026-12-01 12:00'] as $at) {
            $this->assertTrue(app(OpeningStatus::class)->for($taberna, CarbonImmutable::parse($at, 'Europe/Lisbon'))['is_open'], "fechado às {$at}");
        }
    }
}
