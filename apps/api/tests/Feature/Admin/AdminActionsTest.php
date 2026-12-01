<?php

namespace Tests\Feature\Admin;

use App\Actions\CreateRestaurant;
use App\Billing\FakeBillingGateway;
use App\Jobs\IssueSubscriptionInvoice;
use App\Jobs\PurgeSiteCache;
use App\Mail\Admin\AccountBlocked;
use App\Mail\Admin\RestaurantSuspendedByQMenu;
use App\Mail\Admin\TrialExtended;
use App\Mail\SubscriptionInvoiceIssued;
use App\Models\AdminAction;
use App\Models\Restaurant;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $owner;

    private Restaurant $r;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null, 'qmenu.billing.driver' => 'fake', 'qmenu.invoicing' => 'fake']);
        Storage::fake('public');
        Mail::fake();
        Queue::fake([PurgeSiteCache::class]);
        FakeBillingGateway::$calls = [];
        FakeBillingGateway::$fail = false;
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 10:00', 'Europe/Lisbon'));
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_super_admin' => true, 'two_factor_secret' => (new Google2FA)->generateSecretKey(), 'two_factor_confirmed_at' => now()])->save();
        $this->owner = User::factory()->create(['email' => 'ze@tasca.pt']);
        $this->actingAs($this->owner);
        $this->r = app(CreateRestaurant::class)->handle($this->owner, [
            'name' => 'Tasca do Zé', 'service_mode' => 'mesa', 'slug' => 'tasca-do-ze', 'nif' => '503504564', 'locales' => ['pt'],
            'hours' => [['weekday' => 2, 'opens' => '12:00', 'closes' => '15:00']],
        ]);
        $this->r->update(['is_active' => true]);
    }

    protected function tearDown(): void
    {
        FakeBillingGateway::$fail = false;
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin)->withSession(['admin_2fa_at' => now()->timestamp, 'admin_2fa_user' => $this->admin->id]);
    }

    private function act(string $path, array $data = [])
    {
        return $this->asAdmin()->post("/admin/restaurantes/{$this->r->id}/{$path}", $data);
    }

    public function test_suspend_requires_a_reason_pauses_billing_logs_and_emails(): void
    {
        $this->r->update(['stripe_subscription_id' => 'sub_1', 'subscription_status' => 'active']);

        $this->act('suspender')->assertSessionHasErrors(['reason' => 'Indique o motivo.']);
        $this->assertNull($this->r->fresh()->admin_suspended_at);

        $this->act('suspender', ['reason' => 'Fraude'])->assertSessionHas('success');

        $r = $this->r->fresh();
        $this->assertNotNull($r->admin_suspended_at);
        $this->assertSame('Fraude', $r->admin_suspended_reason);
        $this->assertSame([['pauseCollection', $r->id]], FakeBillingGateway::$calls);
        $this->assertSame('Fraude', AdminAction::where('action', 'restaurant.suspend')->value('reason'));
        Mail::assertSent(RestaurantSuspendedByQMenu::class, fn ($m) => $m->hasTo('ze@tasca.pt'));
        Queue::assertPushed(PurgeSiteCache::class);
    }

    public function test_reactivate_resumes_billing_only_when_no_other_admin_action_is_active(): void
    {
        $this->r->update(['stripe_subscription_id' => 'sub_1', 'subscription_status' => 'active']);
        $this->act('suspender', ['reason' => 'Fraude']);
        $this->act('tirar-do-ar', ['reason' => 'Conteúdo abusivo']);
        FakeBillingGateway::$calls = [];

        $this->act('reativar')->assertSessionHas('success');
        $this->assertNull($this->r->fresh()->admin_suspended_at);
        $this->assertSame([], FakeBillingGateway::$calls);

        $this->act('repor-no-ar')->assertSessionHas('success');
        $this->assertNull($this->r->fresh()->admin_offline_at);
        $this->assertSame([['resumeCollection', $this->r->id]], FakeBillingGateway::$calls);
    }

    public function test_stripe_failure_changes_nothing(): void
    {
        $this->r->update(['stripe_subscription_id' => 'sub_1', 'subscription_status' => 'active']);
        FakeBillingGateway::$fail = true;

        $this->act('suspender', ['reason' => 'Fraude'])->assertSessionHasErrors(['action' => 'O Stripe não respondeu. Nada foi alterado.']);

        $this->assertNull($this->r->fresh()->admin_suspended_at);
        $this->assertSame(0, AdminAction::count());
        Mail::assertNothingSent();
    }

    public function test_take_offline_purges_the_site_and_bring_online_restores_it(): void
    {
        $this->act('tirar-do-ar')->assertSessionHasErrors('reason');
        $this->act('tirar-do-ar', ['reason' => 'Conteúdo abusivo'])->assertSessionHas('success');
        $this->getJson('/api/public/v1/sites/tasca-do-ze.qmenu.pt')->assertStatus(410);

        $this->act('repor-no-ar')->assertSessionHas('success');
        $this->getJson('/api/public/v1/sites/tasca-do-ze.qmenu.pt')->assertOk();
        Queue::assertPushed(PurgeSiteCache::class); // único por restaurante enquanto está na fila
    }

    public function test_extend_trial_reactivates_a_trial_suspension_and_is_refused_with_a_subscription(): void
    {
        $this->r->update(['trial_ends_at' => now()->subDays(2), 'suspended_at' => now()->subDay(), 'billing_notices' => ['trial_soon' => 'x']]);

        $this->act('dias-gratis', ['days' => 14])->assertSessionHas('success');

        $r = $this->r->fresh();
        $this->assertTrue($r->trial_ends_at->equalTo(now()->addDays(14)));
        $this->assertNull($r->suspended_at);
        $this->assertNull($r->billing_notices);
        $this->assertTrue($r->acceptsOrders());
        Mail::assertSent(TrialExtended::class);

        $r->update(['stripe_subscription_id' => 'sub_1']);
        $this->act('dias-gratis', ['days' => 7])->assertSessionHasErrors(['action' => 'O dono já tem cartão: gerir no Stripe.']);
        $this->act('dias-gratis', ['days' => 200])->assertSessionHasErrors('days');
    }

    public function test_exempt_cancels_at_period_end_and_unexempt_returns_to_normal(): void
    {
        $this->r->update(['stripe_subscription_id' => 'sub_1', 'subscription_status' => 'active']);

        $this->act('isentar')->assertSessionHas('success');
        $this->assertTrue($this->r->fresh()->billing_exempt);
        $this->assertSame([['cancelAtPeriodEnd', $this->r->id]], FakeBillingGateway::$calls);

        $this->act('retirar-isencao')->assertSessionHas('success');
        $this->assertFalse($this->r->fresh()->billing_exempt);
        $this->assertSame(2, AdminAction::count());
    }

    public function test_mark_invoice_issued_by_hand_shows_it_and_emails_the_owner(): void
    {
        $invoice = SubscriptionInvoice::create(['restaurant_id' => $this->r->id, 'stripe_invoice_id' => 'in_1', 'period_start' => now(), 'net_cents' => 1900, 'vat_rate' => 23, 'vat_cents' => 437, 'status' => 'failed', 'error' => 'x']);

        $this->asAdmin()->post("/admin/faturas/{$invoice->id}/emitida", [])->assertSessionHasErrors('number');
        $this->asAdmin()->post("/admin/faturas/{$invoice->id}/emitida", ['number' => 'FR 2026/12', 'atcud' => 'ABC-12'])->assertSessionHas('success');

        $invoice->refresh();
        $this->assertSame(['issued', 'FR 2026/12', 'ABC-12'], [$invoice->status, $invoice->number, $invoice->atcud]);
        Mail::assertSent(SubscriptionInvoiceIssued::class, fn ($m) => $m->hasTo('ze@tasca.pt'));

        config(['qmenu.invoicing' => 'live']);
        Http::fake();
        (new IssueSubscriptionInvoice($invoice->id))->handle();
        Http::assertNothingSent();
    }

    public function test_block_and_unblock_a_person_but_never_a_super_admin(): void
    {
        $this->asAdmin()->post("/admin/pessoas/{$this->owner->id}/bloquear", [])->assertSessionHasErrors('reason');
        $this->asAdmin()->post("/admin/pessoas/{$this->owner->id}/bloquear", ['reason' => 'Fraude'])->assertSessionHas('success');
        $this->assertTrue($this->owner->fresh()->isBlocked());
        Mail::assertSent(AccountBlocked::class, fn ($m) => $m->hasTo('ze@tasca.pt'));

        $this->asAdmin()->post("/admin/pessoas/{$this->owner->id}/desbloquear")->assertSessionHas('success');
        $this->assertFalse($this->owner->fresh()->isBlocked());

        $other = User::factory()->create();
        $other->forceFill(['is_super_admin' => true])->save();
        $this->asAdmin()->post("/admin/pessoas/{$other->id}/bloquear", ['reason' => 'x'])->assertSessionHasErrors(['action' => 'Não é possível bloquear um super admin.']);
        $this->asAdmin()->post("/admin/pessoas/{$this->admin->id}/bloquear", ['reason' => 'x'])->assertSessionHasErrors(['action' => 'Não é possível bloquear um super admin.']);
    }
}
