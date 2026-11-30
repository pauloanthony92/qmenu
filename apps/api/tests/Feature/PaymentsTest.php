<?php

namespace Tests\Feature;

use App\Invoicing\FakeInvoicingProvider;
use App\Invoicing\InvoiceXpressProvider;
use App\Jobs\IssueInvoice;
use App\Models\Dish;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\TableSession;
use App\Support\Nif;
use App\Support\TableToken;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class PaymentsTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $taberna;

    private string $session;

    protected function setUp(): void
    {
        parent::setUp();

        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null, 'qmenu.payments' => 'fake', 'qmenu.invoicing' => 'fake']);
        FakeInvoicingProvider::$issued = [];
        Storage::fake('public');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-29 20:30', 'Europe/Lisbon'));
        $this->seed(DemoRestaurantsSeeder::class);
        $this->taberna = Restaurant::where('slug', 'taberna')->first();

        // Mesa 12: 2 × polvo com legumes (20,00 €) + 1 vinho verde (4,50 €, IVA 23%) = 44,50 €
        $polvo = Dish::whereJsonContains('name->pt', 'Polvo à lagareiro')->first();
        $legumes = $polvo->optionGroups->first()->options->last()->id;
        $this->session = $this->order([
            ['dish_id' => $polvo->id, 'quantity' => 2, 'option_ids' => [$legumes]],
            ['dish_id' => Dish::whereJsonContains('name->pt', 'Vinho verde · copo')->value('id'), 'quantity' => 1],
        ])->json('session_id');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function order(array $items)
    {
        $table = $this->taberna->tables()->where('label', '12')->first();

        return $this->postJson('/api/public/v1/sites/taberna.qmenu.pt/orders', [
            'table' => ['label' => '12', 'token' => TableToken::for($table)],
            'items' => $items,
        ])->assertCreated();
    }

    private function pay(array $data)
    {
        return $this->postJson("/api/public/v1/table-sessions/{$this->session}/payments", $data + ['method' => 'mbway']);
    }

    private function confirm(string $paymentId, string $result = 'succeeded')
    {
        return $this->postJson("/api/public/v1/payments/{$paymentId}/simulate", ['result' => $result])->assertOk();
    }

    public function test_the_bill_lists_every_unit_with_what_is_paid_and_missing(): void
    {
        $this->getJson("/api/public/v1/table-sessions/{$this->session}/bill")
            ->assertOk()
            ->assertJsonPath('total_cents', 4450)
            ->assertJsonPath('remaining_cents', 4450)
            ->assertJsonCount(3, 'units')
            ->assertJsonPath('units.0.price_cents', 2000)
            ->assertJsonPath('split', ['equal' => true, 'items' => true])
            ->assertJsonPath('methods', ['mbway', 'card', 'wallet']);
    }

    public function test_paying_everything_closes_the_table_and_issues_the_invoice(): void
    {
        $start = $this->pay(['mode' => 'all', 'tip_cents' => 445, 'nif' => '503504564', 'email' => 'ana@exemplo.pt'])
            ->assertCreated()
            ->assertJsonPath('amount_cents', 4450)
            ->assertJsonPath('tip_cents', 445)
            ->assertJsonPath('gateway.provider', 'fake');

        $this->confirm($start->json('id'))
            ->assertJsonPath('status', 'succeeded')
            ->assertJsonPath('remaining_cents', 0)
            ->assertJsonPath('invoice.status', 'issued')
            ->assertJsonPath('invoice.number', 'FR SIM/1287')
            ->assertJsonPath('invoice.simulated', true); // o recibo avisa que não tem validade fiscal

        config(['qmenu.invoicing' => 'invoicexpress']);
        $this->getJson("/api/public/v1/payments/{$start->json('id')}")->assertJsonPath('invoice.simulated', false);
        config(['qmenu.invoicing' => 'fake']);

        $this->assertNotNull(TableSession::where('public_id', $this->session)->first()->closed_at);

        // A fatura tem o valor da conta (sem gorjeta), repartido por taxa de IVA.
        $doc = FakeInvoicingProvider::$issued[0];
        $this->assertSame('503504564', $doc['nif']);
        $this->assertSame([[13, 4000], [23, 450]], array_map(fn ($l) => [$l['vat_rate'], $l['gross_cents']], $doc['lines']));
    }

    public function test_equal_parts_close_the_table_after_the_last_part(): void
    {
        $first = $this->pay(['mode' => 'equal', 'parts' => 2])->assertCreated()->assertJsonPath('amount_cents', 2225);
        $this->confirm($first->json('id'))->assertJsonPath('remaining_cents', 2225);
        $this->assertNull(TableSession::where('public_id', $this->session)->first()->closed_at);

        // Depois de pagar em partes iguais já não se sabe que pratos estão pagos: por itens fica indisponível.
        $this->pay(['mode' => 'items', 'units' => ['1-1']])->assertUnprocessable()->assertJsonValidationErrors('mode');

        $second = $this->pay(['mode' => 'equal', 'parts' => 2])->assertCreated()->assertJsonPath('amount_cents', 2225);
        $this->confirm($second->json('id'))->assertJsonPath('remaining_cents', 0);
        $this->assertNotNull(TableSession::where('public_id', $this->session)->first()->closed_at);
    }

    public function test_paying_by_items_never_charges_the_same_item_twice(): void
    {
        $keys = collect($this->getJson("/api/public/v1/table-sessions/{$this->session}/bill")->json('units'))->pluck('key');

        $mine = $this->pay(['mode' => 'items', 'units' => [$keys[0], $keys[2]]])->assertCreated()->assertJsonPath('amount_cents', 2450);
        $this->confirm($mine->json('id'));

        $this->pay(['mode' => 'items', 'units' => [$keys[0]]])
            ->assertUnprocessable()->assertJsonValidationErrors('units');

        $this->getJson("/api/public/v1/table-sessions/{$this->session}/bill")
            ->assertJsonPath('units.0.paid', true)
            ->assertJsonPath('remaining_cents', 2000);

        // A fatura do modo por itens tem os próprios pratos.
        $this->assertSame(['Polvo à lagareiro', 'Vinho verde · copo'], array_column(FakeInvoicingProvider::$issued[0]['lines'], 'name'));
    }

    public function test_two_people_paying_at_once_cannot_both_pay_the_rest(): void
    {
        $this->pay(['mode' => 'all'])->assertCreated(); // MB WAY à espera de confirmação

        $this->pay(['mode' => 'all'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mode' => 'Outra pessoa está a pagar o que falta. Aguarde um momento.']);
    }

    public function test_a_failed_payment_frees_the_amount_again(): void
    {
        $first = $this->pay(['mode' => 'all'])->assertCreated();
        $this->confirm($first->json('id'), 'failed')->assertJsonPath('status', 'failed');

        $this->pay(['mode' => 'all'])->assertCreated()->assertJsonPath('amount_cents', 4450);
    }

    public function test_rejects_invalid_nif_unknown_methods_and_restaurants_without_payments(): void
    {
        $this->pay(['mode' => 'all', 'nif' => '123456780'])->assertUnprocessable()->assertJsonValidationErrors('nif');
        $this->pay(['mode' => 'all', 'method' => 'bitcoin'])->assertUnprocessable()->assertJsonValidationErrors('method');

        config(['qmenu.payments' => 'stripe']); // o restaurante ainda não ligou o Stripe
        $this->pay(['mode' => 'all'])->assertUnprocessable()
            ->assertJsonValidationErrors(['method' => 'Este restaurante ainda não aceita pagamentos pela QMenu. Peça a conta ao empregado.']);
    }

    public function test_stripe_webhook_requires_a_valid_signature_and_settles_the_payment(): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_teste']);
        $id = $this->pay(['mode' => 'all'])->json('id');
        $intent = Payment::where('public_id', $id)->value('provider_intent_id');
        $payload = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => 'payment_intent.succeeded', 'data' => ['object' => ['id' => $intent, 'object' => 'payment_intent']]]);

        $this->call('POST', '/api/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't=1,v1=falsa', 'CONTENT_TYPE' => 'application/json'], $payload)
            ->assertStatus(400);

        $t = time();
        $signature = "t={$t},v1=".hash_hmac('sha256', "{$t}.{$payload}", 'whsec_teste');
        $this->call('POST', '/api/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $payload)
            ->assertOk();

        $this->assertSame('succeeded', Payment::where('public_id', $id)->value('status'));
    }

    public function test_an_invoice_that_keeps_failing_is_flagged_for_the_restaurant(): void
    {
        $id = $this->pay(['mode' => 'all'])->json('id');
        $payment = Payment::where('public_id', $id)->first();

        (new IssueInvoice($payment->id))->failed(new RuntimeException('O InvoiceXpress não respondeu a tempo.'));

        $this->assertSame('failed', $payment->fresh()->invoice_status);
        $this->assertSame('O InvoiceXpress não respondeu a tempo.', $payment->fresh()->invoice_error);
    }

    public function test_invoicexpress_receives_net_prices_with_the_vat_rate_and_the_document_is_finalized(): void
    {
        $this->taberna->update(['invoicing_provider' => 'invoicexpress', 'invoicing_account' => 'tabernadolargo', 'invoicing_api_key' => 'chave-secreta']);
        Http::fake([
            'tabernadolargo.app.invoicexpress.com/invoice_receipts.json*' => Http::response(['invoice_receipt' => ['id' => 99]]),
            'tabernadolargo.app.invoicexpress.com/invoice_receipts/99/change-state.json*' => Http::response(['invoice_receipt' => ['id' => 99, 'status' => 'settled']]),
            'tabernadolargo.app.invoicexpress.com/invoice_receipts/99.json*' => Http::response(['invoice_receipt' => ['id' => 99, 'inverted_sequence_number' => 'FR A/1287', 'atcud' => 'JFK2ZD3M-1287', 'permalink' => 'https://exemplo/fr-1287']]),
        ]);

        $result = (new InvoiceXpressProvider)->issueInvoiceReceipt($this->taberna->fresh(), [
            'date' => '29/11/2026', 'nif' => '503504564', 'email' => null, 'reference' => 'QMenu teste',
            'lines' => [['name' => 'Consumo mesa 12 (IVA 13%)', 'gross_cents' => 1850, 'vat_rate' => 13, 'quantity' => 1]],
        ]);

        $this->assertSame(['number' => 'FR A/1287', 'atcud' => 'JFK2ZD3M-1287', 'url' => 'https://exemplo/fr-1287'], $result);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/invoice_receipts.json?api_key=chave-secreta')
            && $r['invoice_receipt']['client']['fiscal_id'] === '503504564'
            && $r['invoice_receipt']['items'][0]['unit_price'] === '16.371681'
            && $r['invoice_receipt']['items'][0]['tax']['name'] === 'IVA13');
        Http::assertSent(fn ($r) => $r->method() === 'PUT' && $r['invoice_receipt']['state'] === 'finalized');
    }

    public function test_nif_check_digit(): void
    {
        $this->assertTrue(Nif::valid('503504564'));
        $this->assertTrue(Nif::valid('123456789'));
        $this->assertFalse(Nif::valid('123456780'));
        $this->assertFalse(Nif::valid('412345678'));
        $this->assertFalse(Nif::valid('12345678'));
    }
}
