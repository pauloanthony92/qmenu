<?php

namespace Tests\Feature\Admin;

use App\Actions\CreateRestaurant;
use App\Admin\AdminState;
use App\Billing\BillingGateway;
use App\Billing\FakeBillingGateway;
use App\Invoicing\FakeInvoicingProvider;
use App\Models\Restaurant;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminStatesTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_teste';

    private User $owner;

    private Restaurant $r;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null, 'qmenu.invoicing' => 'fake', 'qmenu.billing.driver' => 'fake',
            'qmenu.billing.stripe_webhook_secret' => self::SECRET, 'qmenu.support_email' => 'ajuda@qmenu.pt']);
        Storage::fake('public');
        Mail::fake();
        FakeBillingGateway::$calls = [];
        FakeInvoicingProvider::$issued = [];
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 10:00', 'Europe/Lisbon'));
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner);
        $this->r = app(CreateRestaurant::class)->handle($this->owner, [
            'name' => 'Tasca do Zé', 'service_mode' => 'mesa', 'slug' => 'tasca-do-ze', 'nif' => '503504564', 'locales' => ['pt'],
            'hours' => [['weekday' => 2, 'opens' => '12:00', 'closes' => '15:00']],
        ]);
        $this->r->update(['is_active' => true, 'stripe_customer_id' => 'cus_1']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_admin_suspension_stops_orders_and_a_payment_does_not_lift_it(): void
    {
        $this->r->update(['admin_suspended_at' => now(), 'admin_suspended_reason' => 'Fraude', 'subscription_status' => 'active']);
        $this->assertFalse($this->r->fresh()->acceptsOrders());
        $this->getJson('/api/public/v1/sites/tasca-do-ze.qmenu.pt')->assertOk()->assertJsonPath('ordering.enabled', false);

        $start = CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Lisbon');
        $payload = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => 'invoice.paid', 'data' => ['object' => [
            'id' => 'in_1', 'object' => 'invoice', 'customer' => 'cus_1', 'amount_paid' => 2337, 'total' => 2337, 'total_excluding_tax' => 1900,
            'lines' => ['data' => [['period' => ['start' => $start->getTimestamp(), 'end' => $start->addMonth()->getTimestamp()]]]],
        ]]]);
        $t = time();
        $this->call('POST', '/api/stripe/billing-webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$t},v1=".hash_hmac('sha256', "{$t}.{$payload}", self::SECRET), 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();

        $this->assertSame(1, SubscriptionInvoice::count());
        $this->assertNotNull($this->r->fresh()->admin_suspended_at);
        $this->assertFalse($this->r->fresh()->acceptsOrders());
    }

    public function test_admin_offline_hides_the_site_and_the_preview_but_not_the_panel(): void
    {
        $this->r->update(['admin_offline_at' => now(), 'admin_offline_reason' => 'Conteúdo abusivo']);
        $token = \App\Support\PreviewToken::for($this->r);

        $this->getJson('/api/public/v1/sites/tasca-do-ze.qmenu.pt')->assertStatus(410);
        $this->getJson("/api/public/v1/sites/tasca-do-ze.qmenu.pt?preview={$token}")->assertStatus(410);
        $this->assertFalse($this->r->fresh()->acceptsOrders());
        $this->get('/menu')->assertOk();
    }

    public function test_admin_suspension_sends_the_team_to_the_subscription_page_with_a_message(): void
    {
        $this->r->update(['admin_suspended_at' => now(), 'admin_suspended_reason' => 'Fraude']);

        $this->get('/menu')->assertRedirect('/mensalidade');
        $this->get('/mensalidade')->assertInertia(fn (Assert $page) => $page->where('subscription.state', 'admin_suspended')->where('subscription.support_email', 'ajuda@qmenu.pt'));
    }

    public function test_state_priority(): void
    {
        $r = $this->r;
        $state = fn (array $attrs) => AdminState::for((clone $r)->forceFill($attrs));

        $this->assertSame('trial', $state([]));
        $this->assertSame('active', $state(['subscription_status' => 'active']));
        $this->assertSame('past_due', $state(['subscription_status' => 'past_due']));
        $this->assertSame('suspended', $state(['suspended_at' => now()]));
        $this->assertSame('offline', $state(['suspended_at' => now(), 'offline_at' => now()]));
        $this->assertSame('admin_suspended', $state(['admin_suspended_at' => now(), 'suspended_at' => now(), 'offline_at' => now()]));
        $this->assertSame('admin_offline', $state(['admin_suspended_at' => now(), 'admin_offline_at' => now()]));
        $this->assertSame('exempt', $state(['billing_exempt' => true, 'admin_offline_at' => now()]));
        $this->assertSame('Suspenso pela QMenu', AdminState::LABELS['admin_suspended']);
    }

    public function test_gateway_calls_are_skipped_without_subscription(): void
    {
        $gateway = app(BillingGateway::class);
        $gateway->pauseCollection($this->r);
        $this->assertSame([], FakeBillingGateway::$calls);

        $this->r->update(['stripe_subscription_id' => 'sub_1']);
        $gateway->pauseCollection($this->r);
        $gateway->resumeCollection($this->r);
        $gateway->cancelAtPeriodEnd($this->r);
        $this->assertSame([['pauseCollection', $this->r->id], ['resumeCollection', $this->r->id], ['cancelAtPeriodEnd', $this->r->id]], FakeBillingGateway::$calls);
    }
}
