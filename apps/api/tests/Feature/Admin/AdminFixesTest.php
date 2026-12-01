<?php

namespace Tests\Feature\Admin;

use App\Actions\CreateRestaurant;
use App\Billing\FakeBillingGateway;
use App\Models\Restaurant;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** Correções da revisão final do super admin. */
class AdminFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Restaurant $r;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null, 'qmenu.billing.driver' => 'fake', 'qmenu.invoicing' => 'fake', 'qmenu.admin_two_factor' => true]);
        Storage::fake('public');
        Mail::fake();
        FakeBillingGateway::$calls = [];
        $this->at('2026-12-01 10:00');
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_super_admin' => true, 'two_factor_secret' => (new Google2FA)->generateSecretKey(), 'two_factor_confirmed_at' => now()])->save();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $this->r = app(CreateRestaurant::class)->handle($owner, [
            'name' => 'Tasca do Zé', 'service_mode' => 'mesa', 'slug' => 'tasca-do-ze', 'nif' => '503504564', 'locales' => ['pt'],
            'hours' => [['weekday' => 2, 'opens' => '12:00', 'closes' => '15:00']],
        ]);
        $this->r->update(['is_active' => true]);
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

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin)->withSession(['admin_2fa_at' => now()->timestamp, 'admin_2fa_user' => $this->admin->id]);
    }

    // 1. A tarefa das mensalidades não mexe em restaurantes travados pela QMenu, e reativar não deixa a mensalidade "atrasada".
    public function test_billing_housekeeping_leaves_qmenu_suspensions_alone_and_reactivation_is_not_overdue(): void
    {
        $this->r->update(['stripe_subscription_id' => 'sub_1', 'subscription_status' => 'active', 'paid_until' => CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Lisbon')]);
        $this->asAdmin()->post("/admin/restaurantes/{$this->r->id}/suspender", ['reason' => 'Fraude']);

        $this->at('2027-02-01 10:00'); // muito depois do "pago até"
        $this->artisan('qmenu:mensalidades');
        $r = $this->r->fresh();
        $this->assertSame('active', $r->subscription_status);
        $this->assertNull($r->suspended_at);
        $this->assertNull($r->offline_at);

        $this->asAdmin()->post("/admin/restaurantes/{$this->r->id}/reativar")->assertSessionHas('success');
        $this->assertTrue($this->r->fresh()->paid_until->isFuture());
        $this->artisan('qmenu:mensalidades');
        $this->assertSame('active', $this->r->fresh()->subscription_status);
        $this->assertTrue($this->r->fresh()->acceptsOrders());
    }

    // 2. Várias tentativas erradas bloqueiam o código do telemóvel durante um tempo, mesmo com o código certo a seguir.
    public function test_second_factor_locks_after_repeated_wrong_codes(): void
    {
        $this->actingAs($this->admin);
        foreach (range(1, 5) as $_) {
            $this->post('/admin/2fa', ['code' => '000000']);
        }
        $right = (new Google2FA)->getCurrentOtp($this->admin->two_factor_secret);

        $this->post('/admin/2fa', ['code' => $right])->assertSessionHasErrors(['code' => 'Demasiadas tentativas. Tente de novo dentro de 15 minutos.']);
        $this->get('/admin')->assertRedirect('/admin/2fa');
    }

    // 4. O mesmo código não serve duas vezes.
    public function test_the_same_code_cannot_be_used_twice(): void
    {
        $code = (new Google2FA)->getCurrentOtp($this->admin->two_factor_secret);

        $this->actingAs($this->admin)->post('/admin/2fa', ['code' => $code])->assertRedirect('/admin');
        $this->flushSession();
        $this->actingAs($this->admin->fresh())->post('/admin/2fa', ['code' => $code])->assertSessionHasErrors(['code' => 'Código inválido.']);
    }

    // 4b. A marca do segundo fator pertence à pessoa: noutra conta na mesma sessão não serve.
    public function test_the_second_factor_mark_belongs_to_the_person(): void
    {
        $other = User::factory()->create();
        $other->forceFill(['is_super_admin' => true, 'two_factor_secret' => (new Google2FA)->generateSecretKey(), 'two_factor_confirmed_at' => now()])->save();

        $this->actingAs($other)->withSession(['admin_2fa_at' => now()->timestamp, 'admin_2fa_user' => $this->admin->id])->get('/admin')->assertRedirect('/admin/2fa');
    }

    // 5. Uma fatura já emitida nunca é sobreposta à mão.
    public function test_an_issued_invoice_cannot_be_overwritten_by_hand(): void
    {
        $invoice = SubscriptionInvoice::create(['restaurant_id' => $this->r->id, 'stripe_invoice_id' => 'in_1', 'period_start' => now(), 'net_cents' => 1900, 'vat_rate' => 23, 'vat_cents' => 437, 'status' => 'issued', 'number' => 'FR 1/1']);

        $this->asAdmin()->post("/admin/faturas/{$invoice->id}/emitida", ['number' => 'FR 9/9'])->assertSessionHasErrors(['action' => 'Esta fatura já está emitida.']);
        $this->assertSame('FR 1/1', $invoice->fresh()->number);
    }
}
