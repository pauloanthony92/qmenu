<?php

namespace Tests\Feature;

use App\Jobs\IssueInvoice;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PaymentSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $taberna;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null, 'qmenu.payments' => 'stripe', 'qmenu.invoicing' => 'live']);
        Storage::fake('public');
        $this->seed(DemoRestaurantsSeeder::class);
        $this->taberna = Restaurant::where('slug', 'taberna')->first();
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $user->restaurants()->attach($this->taberna->id, ['role' => $role]);

        return $user;
    }

    public function test_only_owners_and_managers_see_payment_settings(): void
    {
        $this->actingAs($this->member('staff'))->get('/pagamentos')->assertForbidden();

        $this->actingAs($this->member('manager'))->get('/pagamentos')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('settings/Payments')
                ->where('stripe.connected', false)
                ->where('invoicing.provider', null)
                ->has('categories', 4)
                ->where('categories.3.vat_rate', 23));
    }

    public function test_connecting_invoicexpress_tests_the_key_and_stores_it_encrypted(): void
    {
        $owner = $this->member('owner');
        Http::fake(['tabernadolargo.app.invoicexpress.com/*' => Http::response(['invoice_receipts' => []])]);

        $this->actingAs($owner)->put('/pagamentos/faturacao', ['provider' => 'invoicexpress', 'account' => 'tabernadolargo', 'api_key' => 'chave-secreta'])
            ->assertSessionHas('success', 'Faturação ligada ao InvoiceXpress.');

        $fresh = $this->taberna->fresh();
        $this->assertSame('chave-secreta', $fresh->invoicing_api_key);
        $this->assertNotSame('chave-secreta', \DB::table('restaurants')->where('id', $fresh->id)->value('invoicing_api_key'));
    }

    public function test_a_rejected_key_is_not_saved(): void
    {
        Http::fake(['*' => Http::response(['errors' => ['Unauthorized']], 401)]);

        $this->actingAs($this->member('owner'))->put('/pagamentos/faturacao', ['provider' => 'invoicexpress', 'account' => 'tabernadolargo', 'api_key' => 'errada'])
            ->assertSessionHasErrors('api_key');
        $this->assertNull($this->taberna->fresh()->invoicing_provider);
    }

    public function test_moloni_is_not_available_yet(): void
    {
        $this->actingAs($this->member('owner'))->put('/pagamentos/faturacao', ['provider' => 'moloni', 'api_key' => 'x'])
            ->assertSessionHasErrors(['provider' => 'A ligação ao Moloni ainda não está disponível. Por agora, use o InvoiceXpress.']);
    }

    public function test_rules_keep_waiter_payment_and_save_vat_rates(): void
    {
        $food = $this->taberna->categories()->where('slug', 'pratos')->first();

        $this->actingAs($this->member('owner'))->put('/pagamentos/regras', [
            'methods' => ['card'], 'tips' => [10], 'split' => ['equal' => true, 'items' => false], 'vat' => [$food->id => 23],
        ])->assertSessionHas('success');

        $r = $this->taberna->fresh();
        $this->assertSame(['card', 'waiter'], $r->payment_methods);
        $this->assertSame([10], $r->tip_percentages);
        $this->assertFalse($r->split_items);
        $this->assertSame(23, $food->fresh()->vat_rate);
    }

    public function test_retrying_a_failed_invoice_queues_it_again(): void
    {
        Queue::fake();
        $session = $this->taberna->tables()->first()->openSession();
        $payment = Payment::create([
            'restaurant_id' => $this->taberna->id, 'table_session_id' => $session->id, 'split_mode' => 'all',
            'amount_cents' => 1000, 'method' => 'card', 'status' => 'succeeded', 'paid_at' => now(),
            'invoice_status' => 'failed', 'invoice_error' => 'Timeout',
        ]);

        $this->actingAs($this->member('owner'))->post("/pagamentos/faturas/{$payment->public_id}/repetir")->assertSessionHas('success');

        $this->assertSame('pending', $payment->fresh()->invoice_status);
        Queue::assertPushed(IssueInvoice::class);
    }
}
