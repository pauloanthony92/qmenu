<?php

namespace Tests\Feature;

use App\Actions\CreateRestaurant;
use App\Billing\FakeBillingGateway;
use App\Invoicing\FakeInvoicingProvider;
use App\Jobs\IssueSubscriptionInvoice;
use App\Models\Restaurant;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Correções da revisão final da mensalidade. */
class BillingFixesTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_teste';

    private User $owner;

    private Restaurant $r;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null, 'qmenu.invoicing' => 'fake', 'qmenu.billing.driver' => 'fake',
            'qmenu.billing.stripe_webhook_secret' => self::SECRET,
        ]);
        Storage::fake('public');
        Mail::fake();
        FakeBillingGateway::$checkouts = [];
        FakeInvoicingProvider::$issued = [];
        $this->at('2026-12-01 10:00');
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner);
        $this->r = app(CreateRestaurant::class)->handle($this->owner, [
            'name' => 'Tasca do Zé', 'service_mode' => 'mesa', 'slug' => 'tasca-do-ze', 'nif' => '503504564', 'locales' => ['pt'],
            'hours' => [['weekday' => 2, 'opens' => '12:00', 'closes' => '15:00']],
        ]);
        $this->r->update(['legal_name' => 'Zé, Lda', 'billing_address' => 'Rua 1', 'billing_postcode' => '4000-001', 'billing_city' => 'Porto', 'billing_region' => 'continente', 'stripe_customer_id' => 'cus_1']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function at(string $when): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($when, 'Europe/Lisbon'));
    }

    private function send(string $type, array $object)
    {
        $payload = json_encode(['id' => 'evt_'.uniqid(), 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
        $t = time();

        return $this->call('POST', '/api/stripe/billing-webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$t},v1=".hash_hmac('sha256', "{$t}.{$payload}", self::SECRET), 'CONTENT_TYPE' => 'application/json'], $payload);
    }

    // 1. Stripe exige trial_end a pelo menos 48 h: nas últimas horas, dá-se um pouco mais de tempo grátis.
    public function test_card_in_the_last_48_hours_of_the_trial_still_works(): void
    {
        $this->at('2026-12-14 12:00'); // acaba a 15 dez às 10:00

        $this->post('/mensalidade/cartao')->assertRedirect('/mensalidade/voltar?simulado=1');

        $this->assertGreaterThanOrEqual(now()->addHours(48)->getTimestamp(), FakeBillingGateway::$checkouts[0]['trial_end']);
    }

    // 2. Com uma subscrição viva, "Adicionar cartão" leva à gestão do cartão em vez de criar outra.
    public function test_an_existing_subscription_never_gets_a_second_one(): void
    {
        $this->r->update(['stripe_subscription_id' => 'sub_1', 'subscription_status' => 'past_due', 'suspended_at' => now()]);

        $this->post('/mensalidade/cartao')->assertRedirect('/mensalidade');

        $this->assertSame([], FakeBillingGateway::$checkouts);
    }

    // 3. Apagar uma subscrição antiga não mexe na atual.
    public function test_deleting_an_old_subscription_leaves_the_current_one(): void
    {
        $this->r->update(['stripe_subscription_id' => 'sub_novo', 'subscription_status' => 'active']);

        $this->send('customer.subscription.deleted', ['id' => 'sub_velho', 'object' => 'subscription', 'customer' => 'cus_1'])->assertOk();
        $this->assertSame('active', $this->r->fresh()->subscription_status);

        $this->send('customer.subscription.deleted', ['id' => 'sub_novo', 'object' => 'subscription', 'customer' => 'cus_1'])->assertOk();
        $this->assertSame('canceled', $this->r->fresh()->subscription_status);
    }

    // 4. Cartão adicionado mas a cobrança nunca chegou: passa a pagamento em falta (e suspende 7 dias depois).
    public function test_an_active_subscription_without_payment_falls_behind(): void
    {
        $this->r->update(['stripe_subscription_id' => 'sub_1', 'subscription_status' => 'active', 'paid_until' => CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Lisbon')]);

        $this->at('2026-12-17 10:00');
        $this->artisan('qmenu:mensalidades');
        $this->assertSame('active', $this->r->fresh()->subscription_status);

        $this->at('2026-12-18 11:00');
        $this->artisan('qmenu:mensalidades');
        $this->assertSame('past_due', $this->r->fresh()->subscription_status);

        $this->at('2026-12-25 12:00');
        $this->artisan('qmenu:mensalidades');
        $this->assertNotNull($this->r->fresh()->suspended_at);
    }

    // 5. A fatura da QMenu usa o que o Stripe cobrou, não a configuração.
    public function test_qmenu_invoice_follows_what_stripe_charged(): void
    {
        $start = CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Lisbon');
        $this->send('invoice.paid', ['id' => 'in_1', 'object' => 'invoice', 'customer' => 'cus_1', 'subscription' => 'sub_1', 'amount_paid' => 2318, 'total' => 2318, 'total_excluding_tax' => 1900,
            'lines' => ['data' => [['period' => ['start' => $start->getTimestamp(), 'end' => $start->addMonth()->getTimestamp()]]]]])->assertOk();

        $invoice = SubscriptionInvoice::first();
        $this->assertSame([1900, 418, 22], [$invoice->net_cents, $invoice->vat_cents, $invoice->vat_rate]);
        $this->assertSame(2318, FakeInvoicingProvider::$issued[0]['lines'][0]['gross_cents']);
    }

    // 6. Uma nova tentativa nunca cria uma segunda fatura no InvoiceXpress.
    public function test_retrying_the_invoice_job_never_creates_a_second_document(): void
    {
        config(['qmenu.invoicing' => 'live', 'qmenu.billing.invoicexpress_account' => 'qmenu', 'qmenu.billing.invoicexpress_key' => 'k']);
        $invoice = SubscriptionInvoice::create(['restaurant_id' => $this->r->id, 'stripe_invoice_id' => 'in_1', 'period_start' => now(), 'net_cents' => 1900, 'vat_rate' => 23, 'vat_cents' => 437]);
        $gets = 0;
        Http::fake(function ($request) use (&$gets) {
            if ($request->method() === 'POST') {
                return Http::response(['invoice_receipt' => ['id' => 777]], 201);
            }
            if ($request->method() === 'PUT') {
                return Http::response([], 200);
            }
            $gets++;

            return $gets === 1 ? Http::response('falha', 500) : Http::response(['invoice_receipt' => ['id' => 777, 'sequence_number' => 'FR 1/1', 'atcud' => 'X-1', 'permalink' => 'https://f']], 200);
        });

        try {
            (new IssueSubscriptionInvoice($invoice->id))->handle();
        } catch (\Throwable) {
            // 1.ª tentativa falha depois de criar e finalizar o documento
        }
        (new IssueSubscriptionInvoice($invoice->id))->handle();

        Http::assertSentCount(5); // POST, PUT, GET (falha), PUT (já finalizado: idempotente), GET
        $this->assertSame(1, collect(Http::recorded())->filter(fn ($r) => $r[0]->method() === 'POST')->count());
        $this->assertSame('issued', $invoice->fresh()->status);
    }

    // 7. Suspenso: a equipa acaba o serviço nos pedidos ao vivo, e quem não é dono vê uma explicação.
    public function test_suspension_lets_the_team_finish_service_and_explains_to_non_owners(): void
    {
        $this->r->update(['suspended_at' => now()]);
        $manager = User::factory()->create();
        $manager->restaurants()->attach($this->r->id, ['role' => 'manager']);

        $this->actingAs($manager)->get('/pedidos/sala')->assertOk();
        $this->actingAs($manager)->get('/menu')->assertRedirect('/mensalidade');
        $this->actingAs($manager)->get('/mensalidade')->assertOk()->assertInertia(fn (Assert $page) => $page->where('can_manage', false));
        $this->actingAs($manager)->post('/mensalidade/cartao')->assertForbidden();
    }

    // 8. Mensalidade simulada com faturação real nunca emite faturas reais; e o padrão é o Stripe.
    public function test_simulated_billing_never_issues_real_invoices(): void
    {
        $this->assertStringContainsString("env('QMENU_BILLING', 'stripe')", file_get_contents(config_path('qmenu.php')));
        config(['qmenu.invoicing' => 'live']);
        Queue::fake([IssueSubscriptionInvoice::class]);
        $this->at('2026-12-20 10:00');

        $this->get('/mensalidade/voltar?simulado=1');
        $this->get('/mensalidade/voltar?simulado=1');

        Queue::assertNotPushed(IssueSubscriptionInvoice::class);
        $this->assertSame('active', $this->r->fresh()->subscription_status);
    }

    // 9. O site explica que os pedidos estão desligados (não "estamos fechados").
    public function test_site_says_ordering_is_paused_when_suspended(): void
    {
        $this->r->update(['is_active' => true, 'suspended_at' => now()]);

        $this->getJson('/api/public/v1/sites/tasca-do-ze.qmenu.pt')->assertJsonPath('ordering.enabled', false)->assertJsonPath('ordering.paused', true);
    }
}
