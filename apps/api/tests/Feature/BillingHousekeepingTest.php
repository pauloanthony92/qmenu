<?php

namespace Tests\Feature;

use App\Actions\CreateRestaurant;
use App\Jobs\PurgeSiteCache;
use App\Mail\GoingOfflineSoon;
use App\Mail\RestaurantSuspended;
use App\Mail\TrialEnded;
use App\Mail\TrialEndingSoon;
use App\Models\Restaurant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BillingHousekeepingTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $r;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null]);
        Storage::fake('public');
        Mail::fake();
        Queue::fake([PurgeSiteCache::class]);
        $this->at('2026-12-01 10:00');
        $owner = User::factory()->create(['email' => 'ze@tasca.pt']);
        $this->actingAs($owner);
        // Registo a 1 dez às 10:00: grátis até 15 dez às 10:00.
        $this->r = app(CreateRestaurant::class)->handle($owner, [
            'name' => 'Tasca do Zé', 'service_mode' => 'mesa', 'slug' => 'tasca-do-ze', 'nif' => '503504564', 'locales' => ['pt'],
            'hours' => [['weekday' => 2, 'opens' => '12:00', 'closes' => '15:00']],
        ]);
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

    private function run_(): void
    {
        $this->artisan('qmenu:mensalidades')->assertSuccessful();
    }

    public function test_warns_on_day_10_and_last_day_once_each(): void
    {
        $this->at('2026-12-09 10:00');
        $this->run_();
        Mail::assertNothingSent();

        $this->at('2026-12-11 10:00'); // faltam 4 dias
        $this->run_();
        $this->run_();
        Mail::assertSent(TrialEndingSoon::class, 1);

        $this->at('2026-12-14 12:00'); // último dia
        $this->run_();
        $this->run_();
        Mail::assertSent(TrialEndingSoon::class, 2);
        $this->assertTrue($this->r->fresh()->acceptsOrders());
    }

    public function test_suspends_when_trial_ends_without_card(): void
    {
        $this->at('2026-12-15 11:00');
        $this->run_();

        $this->assertNotNull($this->r->fresh()->suspended_at);
        $this->assertFalse($this->r->fresh()->acceptsOrders());
        Mail::assertSent(TrialEnded::class, fn ($m) => $m->hasTo('ze@tasca.pt'));
    }

    public function test_a_card_added_during_the_trial_prevents_suspension(): void
    {
        $this->r->update(['subscription_status' => 'active', 'paid_until' => $this->r->trial_ends_at]);
        $this->at('2026-12-15 11:00');
        $this->run_();

        $this->assertNull($this->r->fresh()->suspended_at);
    }

    public function test_suspends_7_days_after_a_failed_payment(): void
    {
        $this->r->update(['subscription_status' => 'past_due', 'past_due_since' => CarbonImmutable::parse('2026-12-20 10:00', 'Europe/Lisbon')]);

        $this->at('2026-12-26 10:00');
        $this->run_();
        $this->assertNull($this->r->fresh()->suspended_at);

        $this->at('2026-12-27 10:01');
        $this->run_();
        $this->assertNotNull($this->r->fresh()->suspended_at);
        Mail::assertSent(RestaurantSuspended::class);
    }

    public function test_canceled_stays_active_until_paid_until(): void
    {
        $this->r->update(['subscription_status' => 'canceled', 'paid_until' => CarbonImmutable::parse('2027-01-15 10:00', 'Europe/Lisbon')]);

        $this->at('2027-01-10 10:00');
        $this->run_();
        $this->assertTrue($this->r->fresh()->acceptsOrders());

        $this->at('2027-01-15 11:00');
        $this->run_();
        $this->assertFalse($this->r->fresh()->acceptsOrders());
    }

    public function test_goes_offline_after_30_days_suspended_with_a_warning_7_days_before(): void
    {
        $this->r->update(['is_active' => true, 'suspended_at' => CarbonImmutable::parse('2026-12-16 10:00', 'Europe/Lisbon')]);

        $this->at('2027-01-08 10:00'); // 23 dias
        $this->run_();
        $this->run_();
        Mail::assertSent(GoingOfflineSoon::class, 1);
        $this->assertNull($this->r->fresh()->offline_at);

        $this->at('2027-01-15 10:01'); // 30 dias
        $this->run_();
        $this->assertNotNull($this->r->fresh()->offline_at);
        $this->getJson('/api/public/v1/sites/tasca-do-ze.qmenu.pt')->assertStatus(410);
        Queue::assertPushed(PurgeSiteCache::class);
    }

    public function test_exempt_restaurants_are_never_suspended(): void
    {
        $this->r->update(['billing_exempt' => true]);

        $this->at('2027-03-01 10:00');
        $this->run_();

        $this->assertNull($this->r->fresh()->suspended_at);
        Mail::assertNothingSent();
    }
}
