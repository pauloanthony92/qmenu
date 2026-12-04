<?php

namespace Tests\Feature;

use App\Actions\CreateRestaurant;
use App\Invoicing\FakeInvoicingProvider;
use App\Jobs\IssueSubscriptionInvoice;
use App\Jobs\PurgeSiteCache;
use App\Mail\BillingAlert;
use App\Mail\PaymentFailed;
use App\Mail\SubscriptionInvoiceIssued;
use App\Models\Restaurant;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class BillingWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_teste';

    private Restaurant $r;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null, 'qmenu.invoicing' => 'fake',
            'qmenu.billing.stripe_webhook_secret' => self::SECRET, 'qmenu.billing.alert_email' => 'contas@qmenu.pt',
        ]);
        Storage::fake('public');
        Mail::fake();
        FakeInvoicingProvider::$issued = [];
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Lisbon'));
        $this->owner = User::factory()->create(['email' => 'ze@tasca.pt']);
        $this->actingAs($this->owner);
        $this->r = app(CreateRestaurant::class)->handle($this->owner, [
            'name' => 'Tasca do Zé', 'service_mode' => 'mesa', 'slug' => 'tasca-do-ze', 'nif' => '503504564', 'locales' => ['pt'],
            'hours' => [['weekday' => 2, 'opens' => '12:00', 'closes' => '15:00']],
        ]);
        $this->r->update([
            'legal_name' => 'Zé & Filhos, Lda', 'billing_address' => 'Rua Direita 1', 'billing_postcode' => '4000-001', 'billing_city' => 'Porto',
            'billing_region' => 'continente', 'stripe_customer_id' => 'cus_123',
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function send(string $type, array $object, ?string $secret = self::SECRET)
    {
        $payload = json_encode(['id' => 'evt_'.uniqid(), 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
        $t = time();
        $sig = hash_hmac('sha256', "{$t}.{$payload}", (string) $secret);

        return $this->call('POST', '/api/stripe/billing-webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$t},v1={$sig}", 'CONTENT_TYPE' => 'application/json'], $payload);
    }

    private function paidInvoice(string $id = 'in_1'): array
    {
        $start = CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Lisbon');

        return ['id' => $id, 'object' => 'invoice', 'customer' => 'cus_123', 'subscription' => 'sub_1', 'amount_paid' => 3689,
            'lines' => ['data' => [['period' => ['start' => $start->getTimestamp(), 'end' => $start->addMonth()->getTimestamp()]]]]];
    }

    public function test_requires_a_valid_signature(): void
    {
        $this->send('invoice.paid', $this->paidInvoice(), 'outro')->assertStatus(400);
        $this->assertNull($this->r->fresh()->subscription_status);
    }

    public function test_checkout_completed_links_the_subscription(): void
    {
        $this->send('checkout.session.completed', ['id' => 'cs_1', 'object' => 'checkout.session', 'customer' => 'cus_123', 'subscription' => 'sub_1', 'metadata' => ['restaurant_id' => (string) $this->r->id]])->assertOk();

        $r = $this->r->fresh();
        $this->assertSame('sub_1', $r->stripe_subscription_id);
        $this->assertSame('active', $r->subscription_status);
    }

    public function test_paid_invoice_activates_and_issues_one_qmenu_invoice(): void
    {
        $this->send('invoice.paid', $this->paidInvoice())->assertOk();
        $this->send('invoice.paid', $this->paidInvoice())->assertOk(); // o Stripe pode repetir o aviso

        $r = $this->r->fresh();
        $this->assertSame('active', $r->subscription_status);
        $this->assertTrue($r->paid_until->equalTo(CarbonImmutable::parse('2027-01-15 10:00', 'Europe/Lisbon')));
        $this->assertSame(1, SubscriptionInvoice::count());
        $this->assertCount(1, FakeInvoicingProvider::$issued);

        $doc = FakeInvoicingProvider::$issued[0];
        $this->assertSame('503504564', $doc['nif']);
        $this->assertSame('Zé & Filhos, Lda', $doc['client']['name']);
        $this->assertSame([['name' => 'QMenu — mensalidade de dezembro 2026', 'quantity' => 1, 'gross_cents' => 3689, 'vat_rate' => 23]], $doc['lines']);

        $invoice = SubscriptionInvoice::first();
        $this->assertSame('issued', $invoice->status);
        $this->assertSame([2999, 23, 690], [$invoice->net_cents, $invoice->vat_rate, $invoice->vat_cents]);
        Mail::assertSent(SubscriptionInvoiceIssued::class, fn ($m) => $m->hasTo('ze@tasca.pt'));
    }

    public function test_zero_euro_invoices_are_ignored(): void
    {
        $this->send('invoice.paid', ['amount_paid' => 0] + $this->paidInvoice())->assertOk();

        $this->assertSame(0, SubscriptionInvoice::count());
    }

    public function test_paying_after_suspension_or_offline_restores_everything(): void
    {
        Queue::fake([PurgeSiteCache::class]);
        $this->r->update(['is_active' => true, 'subscription_status' => 'past_due', 'past_due_since' => now()->subDays(40), 'suspended_at' => now()->subDays(33), 'offline_at' => now()->subDays(3)]);
        $tables = $this->r->tables()->count();

        $this->send('invoice.paid', $this->paidInvoice())->assertOk();

        $r = $this->r->fresh();
        $this->assertNull($r->suspended_at);
        $this->assertNull($r->offline_at);
        $this->assertNull($r->past_due_since);
        $this->assertTrue($r->acceptsOrders());
        $this->assertSame($tables, $r->tables()->count());
        Queue::assertPushed(PurgeSiteCache::class);
    }

    public function test_failed_payment_marks_past_due_and_emails_the_owner(): void
    {
        $this->r->update(['subscription_status' => 'active']);

        $this->send('invoice.payment_failed', ['id' => 'in_2', 'object' => 'invoice', 'customer' => 'cus_123', 'subscription' => 'sub_1'])->assertOk();

        $r = $this->r->fresh();
        $this->assertSame('past_due', $r->subscription_status);
        $this->assertNotNull($r->past_due_since);
        $this->assertTrue($r->acceptsOrders()); // ainda funciona durante os 7 dias
        Mail::assertSent(PaymentFailed::class, fn ($m) => $m->hasTo('ze@tasca.pt'));
    }

    public function test_canceled_subscription_keeps_the_paid_month(): void
    {
        $this->r->update(['subscription_status' => 'active', 'paid_until' => now()->addDays(10)]);

        $this->send('customer.subscription.deleted', ['id' => 'sub_1', 'object' => 'subscription', 'customer' => 'cus_123'])->assertOk();

        $this->assertSame('canceled', $this->r->fresh()->subscription_status);
        $this->assertTrue($this->r->fresh()->acceptsOrders());
    }

    public function test_invoice_that_keeps_failing_alerts_qmenu(): void
    {
        $invoice = SubscriptionInvoice::create(['restaurant_id' => $this->r->id, 'stripe_invoice_id' => 'in_9', 'period_start' => now(), 'net_cents' => 1900, 'vat_rate' => 23, 'vat_cents' => 437, 'status' => 'pending']);

        (new IssueSubscriptionInvoice($invoice->id))->failed(new RuntimeException('InvoiceXpress em baixo'));

        $this->assertSame('failed', $invoice->fresh()->status);
        Mail::assertSent(BillingAlert::class, fn ($m) => $m->hasTo('contas@qmenu.pt'));
    }
}
