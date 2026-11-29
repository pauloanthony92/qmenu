<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Events\OrderPlaced;
use App\Events\OrderStatusChanged;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\Table;
use App\Support\TableToken;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use Tests\TestCase;

class PublicOrdersTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $taberna;

    private Table $mesa12;

    protected function setUp(): void
    {
        parent::setUp();

        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null, 'qmenu.internal_secret' => 'segredo']);
        Storage::fake('public');
        // Domingo, 20:30 em Lisboa: Taberna (19:00–23:00) e Aurora (07:30–20:00 → fechada).
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-29 20:30', 'Europe/Lisbon'));
        $this->seed(DemoRestaurantsSeeder::class);

        $this->taberna = Restaurant::where('slug', 'taberna')->first();
        $this->mesa12 = $this->taberna->tables()->where('label', '12')->first();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function dish(string $name): Dish
    {
        return Dish::whereJsonContains('name->pt', $name)->firstOrFail();
    }

    private function optionId(Dish $dish, string $name): int
    {
        return $dish->optionGroups->flatMap->options->first(fn ($o) => $o->name['pt'] === $name)->id;
    }

    private function orderAtTable(array $items, ?string $token = null): TestResponse
    {
        return $this->postJson('/api/public/v1/sites/taberna.qmenu.pt/orders', [
            'table' => ['label' => '12', 'token' => $token ?? TableToken::for($this->mesa12)],
            'items' => $items,
            'locale' => 'pt',
        ]);
    }

    public function test_places_an_order_at_a_table_with_prices_calculated_on_the_server(): void
    {
        Event::fake([OrderPlaced::class]);
        $polvo = $this->dish('Polvo à lagareiro');

        $response = $this->orderAtTable([
            // O browser tenta mandar um preço: é ignorado.
            ['dish_id' => $polvo->id, 'quantity' => 2, 'option_ids' => [$this->optionId($polvo, 'Legumes salteados')], 'note' => ' Sem alho ', 'price_cents' => 1],
            ['dish_id' => $this->dish('Bacalhau à Brás')->id, 'quantity' => 1],
        ]);

        $response->assertCreated()
            ->assertJsonPath('number', 1)
            ->assertJsonPath('status', 'received')
            ->assertJsonPath('table', '12')
            ->assertJsonPath('items.0.unit_price_cents', 2000)
            ->assertJsonPath('items.0.line_total_cents', 4000)
            ->assertJsonPath('items.0.note', 'Sem alho')
            ->assertJsonPath('items.0.options.0.option.pt', 'Legumes salteados')
            ->assertJsonPath('total_cents', 5450);

        $this->assertNotEmpty($response->json('session_id'));
        Event::assertDispatched(OrderPlaced::class);
    }

    public function test_orders_from_the_same_table_share_the_table_bill(): void
    {
        $nata = $this->dish('Pastel de nata');
        $first = $this->orderAtTable([['dish_id' => $nata->id, 'quantity' => 2]])->assertCreated();
        $second = $this->orderAtTable([['dish_id' => $nata->id, 'quantity' => 1]])->assertCreated();

        $this->assertSame($first->json('session_id'), $second->json('session_id'));
        $this->assertSame(2, $second->json('number'));

        $this->getJson('/api/public/v1/table-sessions/'.$first->json('session_id'))
            ->assertOk()
            ->assertJsonPath('table', '12')
            ->assertJsonPath('total_cents', 540)
            ->assertJsonCount(2, 'orders');
    }

    public function test_rejects_orders_with_an_invalid_or_rotated_qr(): void
    {
        $nata = $this->dish('Pastel de nata');

        $this->orderAtTable([['dish_id' => $nata->id, 'quantity' => 1]], 'token-falso')
            ->assertUnprocessable()->assertJsonValidationErrors('table');

        $old = TableToken::for($this->mesa12);
        $this->mesa12->rotateToken();
        $this->orderAtTable([['dish_id' => $nata->id, 'quantity' => 1]], $old)
            ->assertUnprocessable()->assertJsonValidationErrors('table');

        $this->postJson('/api/public/v1/sites/taberna.qmenu.pt/orders', ['items' => [['dish_id' => $nata->id, 'quantity' => 1]]])
            ->assertUnprocessable()->assertJsonValidationErrors('table');
    }

    public function test_checks_the_table_qr_for_the_astro_site(): void
    {
        $this->getJson('/api/public/v1/sites/taberna.qmenu.pt/tables/12?t='.TableToken::for($this->mesa12))
            ->assertOk()->assertJsonPath('label', '12');

        $this->getJson('/api/public/v1/sites/taberna.qmenu.pt/tables/12?t=errado')->assertNotFound();
        $this->getJson('/api/public/v1/sites/taberna.qmenu.pt/tables/99?t=x')->assertNotFound();
    }

    public function test_rejects_sold_out_dishes_and_invalid_options(): void
    {
        $polvo = $this->dish('Polvo à lagareiro');
        $galao = $this->dish('Galão');

        $this->orderAtTable([['dish_id' => $this->dish('Arroz de pato')->id, 'quantity' => 1]])
            ->assertUnprocessable()->assertJsonValidationErrors(['items.0.dish_id' => 'Arroz de pato acabou de esgotar.']);

        // Grupo obrigatório sem escolha.
        $this->orderAtTable([['dish_id' => $polvo->id, 'quantity' => 1]])
            ->assertUnprocessable()->assertJsonValidationErrors(['items.0.option_ids' => 'Escolha uma opção em Acompanhamento.']);

        // Duas opções no mesmo grupo.
        $this->orderAtTable([['dish_id' => $polvo->id, 'quantity' => 1, 'option_ids' => [$this->optionId($polvo, 'Batata a murro'), $this->optionId($polvo, 'Batata cozida')]]])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.option_ids');

        // Opção de outro prato.
        $this->orderAtTable([['dish_id' => $polvo->id, 'quantity' => 1, 'option_ids' => [$this->optionId($polvo, 'Batata a murro'), $this->optionId($galao, 'Magro')]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['items.0.option_ids' => 'Uma das opções escolhidas não existe neste prato.']);

        // Prato de outro restaurante.
        $this->orderAtTable([['dish_id' => $galao->id, 'quantity' => 1]])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.dish_id');

        $this->assertSame(0, Order::count());
    }

    public function test_rejects_orders_when_the_restaurant_is_closed(): void
    {
        // A Aurora fecha às 20:00.
        $this->postJson('/api/public/v1/sites/aurora.qmenu.pt/orders', [
            'items' => [['dish_id' => $this->dish('Café')->id, 'quantity' => 1]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['ordering' => 'Os pedidos estão fechados neste momento.']);
    }

    public function test_counter_orders_need_no_table_and_get_a_daily_number(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 09:00', 'Europe/Lisbon'));
        $cafe = $this->dish('Café');
        $send = fn () => $this->postJson('/api/public/v1/sites/aurora.qmenu.pt/orders', ['items' => [['dish_id' => $cafe->id, 'quantity' => 1]]]);

        $send()->assertCreated()->assertJsonPath('number', 1)->assertJsonPath('table', null)->assertJsonPath('session_id', null);
        $send()->assertCreated()->assertJsonPath('number', 2);

        // No dia seguinte a numeração recomeça.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 09:00', 'Europe/Lisbon'));
        $send()->assertCreated()->assertJsonPath('number', 1);
    }

    public function test_kitchen_moves_the_order_forward_and_the_customer_is_notified(): void
    {
        Event::fake([OrderStatusChanged::class]);
        $id = $this->orderAtTable([['dish_id' => $this->dish('Pastel de nata')->id, 'quantity' => 1]])->json('id');
        $order = Order::where('public_id', $id)->first();

        $order->moveTo(OrderStatus::Preparing);
        $this->getJson("/api/public/v1/orders/$id")->assertOk()->assertJsonPath('status', 'preparing');
        Event::assertDispatched(OrderStatusChanged::class, fn ($e) => $e->order->is($order)
            && $e->broadcastOn()[0]->name === "orders.$id");

        $this->expectException(InvalidArgumentException::class);
        $order->moveTo(OrderStatus::Received);
    }

    public function test_client_ip_header_is_only_trusted_from_the_astro_service(): void
    {
        $nata = $this->dish('Pastel de nata');
        $payload = ['table' => ['label' => '12', 'token' => TableToken::for($this->mesa12)], 'items' => [['dish_id' => $nata->id, 'quantity' => 1]]];

        // Sem o segredo, mudar o cabeçalho de IP não contorna o limite de 20 pedidos por minuto.
        foreach (range(1, 20) as $i) {
            $this->postJson('/api/public/v1/sites/taberna.qmenu.pt/orders', $payload, ['X-QMenu-Client-IP' => "10.0.0.$i"])->assertCreated();
        }
        $this->postJson('/api/public/v1/sites/taberna.qmenu.pt/orders', $payload, ['X-QMenu-Client-IP' => '10.0.0.99'])->assertStatus(429);

        // Com o segredo, o IP do cliente reencaminhado pelo Astro conta à parte.
        $this->postJson('/api/public/v1/sites/taberna.qmenu.pt/orders', $payload, ['X-QMenu-Client-IP' => '10.0.0.99', 'X-QMenu-Internal' => 'segredo'])->assertCreated();
    }
}
