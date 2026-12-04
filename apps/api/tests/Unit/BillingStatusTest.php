<?php

namespace Tests\Unit;

use App\Billing\BillingStatus;
use App\Enums\BillingState;
use App\Models\Restaurant;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class BillingStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-04 10:00', 'Europe/Lisbon'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function restaurant(array $attrs = []): Restaurant
    {
        return (new Restaurant)->forceFill($attrs + ['trial_ends_at' => CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Lisbon'), 'billing_exempt' => false]);
    }

    public function test_states(): void
    {
        $this->assertSame(BillingState::Trial, BillingStatus::for($this->restaurant()));
        $this->assertSame(11, BillingStatus::trialDaysLeft($this->restaurant()));
        $this->assertSame(BillingState::Exempt, BillingStatus::for($this->restaurant(['billing_exempt' => true])));
        $this->assertSame(BillingState::Active, BillingStatus::for($this->restaurant(['subscription_status' => 'active'])));
        $this->assertSame(BillingState::PastDue, BillingStatus::for($this->restaurant(['subscription_status' => 'past_due'])));
        $this->assertSame(BillingState::Suspended, BillingStatus::for($this->restaurant(['suspended_at' => now()])));
        $this->assertSame(BillingState::Offline, BillingStatus::for($this->restaurant(['suspended_at' => now(), 'offline_at' => now()])));
        // Período grátis acabado e ainda não suspenso pelo comando: conta como grátis no último dia, não como ativo.
        $this->assertNull(BillingStatus::trialDaysLeft($this->restaurant(['subscription_status' => 'active'])));
    }

    public function test_orders_stop_only_when_suspended_or_offline(): void
    {
        $this->assertTrue($this->restaurant()->acceptsOrders());
        $this->assertTrue($this->restaurant(['subscription_status' => 'past_due'])->acceptsOrders());
        $this->assertFalse($this->restaurant(['suspended_at' => now()])->acceptsOrders());
        $this->assertFalse($this->restaurant(['suspended_at' => now(), 'offline_at' => now()])->acceptsOrders());
    }

    public function test_vat_rate_follows_the_fiscal_region(): void
    {
        $this->assertSame(23, BillingStatus::vatRate($this->restaurant(['billing_region' => 'continente'])));
        $this->assertSame(22, BillingStatus::vatRate($this->restaurant(['billing_region' => 'madeira'])));
        $this->assertSame(16, BillingStatus::vatRate($this->restaurant(['billing_region' => 'acores'])));
        $this->assertSame(23, BillingStatus::vatRate($this->restaurant()));
        $this->assertSame(['net' => 2999, 'vat' => 690, 'total' => 3689], BillingStatus::price($this->restaurant(['billing_region' => 'continente'])));
        $this->assertSame(['net' => 2999, 'vat' => 480, 'total' => 3479], BillingStatus::price($this->restaurant(['billing_region' => 'acores'])));
    }
}
