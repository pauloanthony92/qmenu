<?php

namespace Tests\Feature;

use App\Events\WaiterCallAnswered;
use App\Events\WaiterCalled;
use App\Models\Restaurant;
use App\Models\User;
use App\Models\WaiterCall;
use App\Support\TableToken;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** O cliente chama o empregado pelo menu; a Sala vê e marca "Atendido". */
class WaiterCallTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $taberna;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null]);
        Storage::fake('public');
        $this->seed(DemoRestaurantsSeeder::class);
        $this->taberna = Restaurant::where('slug', 'taberna')->first();
    }

    private function callWaiter(string $label = '7', ?string $token = null)
    {
        $table = $this->taberna->tables()->where('label', $label)->first();

        return $this->postJson("/api/public/v1/sites/taberna.qmenu.pt/tables/{$label}/call", ['token' => $token ?? TableToken::for($table)]);
    }

    private function member(string $role = 'owner'): User
    {
        $user = User::factory()->create();
        $user->restaurants()->attach($this->taberna->id, ['role' => $role]);

        return $user;
    }

    public function test_customer_calls_and_the_floor_is_told(): void
    {
        Event::fake([WaiterCalled::class]);

        $this->callWaiter()->assertCreated()->assertJson(['ok' => true, 'already' => false]);

        $c = WaiterCall::sole();
        $this->assertSame('7', $c->table->label);
        Event::assertDispatched(WaiterCalled::class, fn ($e) => $e->call->is($c));
    }

    public function test_repeated_calls_within_two_minutes_do_not_pile_up(): void
    {
        $this->callWaiter()->assertCreated();
        $this->callWaiter()->assertOk()->assertJson(['ok' => true, 'already' => true]);
        $this->assertSame(1, WaiterCall::count());

        $this->travel(3)->minutes();
        $this->callWaiter()->assertCreated();
        $this->assertSame(2, WaiterCall::count());
    }

    public function test_invalid_qr_is_refused(): void
    {
        $this->callWaiter('7', 'errado')->assertNotFound();
        $this->assertSame(0, WaiterCall::count());
    }

    public function test_floor_lists_open_calls_and_any_member_answers(): void
    {
        Event::fake([WaiterCallAnswered::class]);
        $this->callWaiter('7')->assertCreated();
        $this->callWaiter('3')->assertCreated();
        $waiter = $this->member('staff');

        $this->actingAs($waiter)->get('/pedidos/sala')->assertInertia(fn (Assert $p) => $p
            ->has('calls', 2)
            ->where('calls.0.table', '7')
            ->where('waiter_calls', 2));

        $id = WaiterCall::whereHas('table', fn ($q) => $q->where('label', '7'))->value('id');
        $this->actingAs($waiter)->post("/pedidos/chamadas/{$id}/atendido")->assertRedirect();
        $this->assertNotNull(WaiterCall::find($id)->answered_at);
        $this->assertSame($waiter->id, WaiterCall::find($id)->answered_by);
        Event::assertDispatched(WaiterCallAnswered::class);

        $this->actingAs($waiter)->get('/pedidos/sala')->assertInertia(fn (Assert $p) => $p->has('calls', 1)->where('waiter_calls', 1));
    }

    public function test_old_calls_disappear_and_other_restaurants_cannot_answer(): void
    {
        $this->callWaiter()->assertCreated();
        $call = WaiterCall::sole();

        $aurora = Restaurant::where('slug', 'aurora')->first();
        $outsider = User::factory()->create();
        $outsider->restaurants()->attach($aurora->id, ['role' => 'owner']);
        $this->actingAs($outsider)->post("/pedidos/chamadas/{$call->id}/atendido")->assertNotFound();
        $this->assertNull($call->fresh()->answered_at);

        $this->travel(3)->hours();
        $this->actingAs($this->member())->get('/pedidos/sala')->assertInertia(fn (Assert $p) => $p->has('calls', 0));
    }
}
