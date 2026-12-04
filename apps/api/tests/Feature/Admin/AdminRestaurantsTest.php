<?php

namespace Tests\Feature\Admin;

use App\Actions\CreateRestaurant;
use App\Admin\AdminLog;
use App\Models\Restaurant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminRestaurantsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null]);
        Storage::fake('public');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 10:00', 'Europe/Lisbon'));
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_super_admin' => true, 'two_factor_secret' => (new Google2FA)->generateSecretKey(), 'two_factor_confirmed_at' => now()])->save();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin)->withSession(['admin_2fa_at' => now()->timestamp, 'admin_2fa_user' => $this->admin->id]);
    }

    private function restaurant(string $slug, array $attrs = [], ?CarbonImmutable $created = null, ?string $nif = '503504564'): Restaurant
    {
        $owner = User::factory()->create(['name' => "Dono {$slug}", 'email' => "{$slug}@x.pt"]);
        $r = app(CreateRestaurant::class)->handle($owner, [
            'name' => ucfirst(str_replace('-', ' ', $slug)), 'service_mode' => 'balcao', 'slug' => $slug, 'nif' => $nif, 'locales' => ['pt'],
            'hours' => [['weekday' => 2, 'opens' => '12:00', 'closes' => '15:00']],
        ]);
        $r->forceFill($attrs + ($created ? ['created_at' => $created] : []))->save();

        return $r->fresh();
    }

    public function test_dashboard_counts_each_restaurant_once_and_monthly_revenue(): void
    {
        $this->restaurant('gratis');
        $this->restaurant('ativo-1', ['subscription_status' => 'active'], CarbonImmutable::parse('2026-11-01'));
        $this->restaurant('ativo-2', ['subscription_status' => 'active', 'is_active' => true], CarbonImmutable::parse('2026-11-01'));
        $this->restaurant('em-falta', ['subscription_status' => 'past_due'], CarbonImmutable::parse('2026-11-01'));
        $this->restaurant('suspenso', ['suspended_at' => now()], CarbonImmutable::parse('2026-11-01'));
        $this->restaurant('suspenso-qmenu', ['subscription_status' => 'active', 'admin_suspended_at' => now()], CarbonImmutable::parse('2026-11-01'));
        $this->restaurant('isento', ['billing_exempt' => true, 'subscription_status' => 'active'], CarbonImmutable::parse('2026-11-01'));

        $this->asAdmin()->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/Dashboard')
            ->where('dashboard.total', 7)
            ->where('dashboard.by_state', ['exempt' => 1, 'admin_offline' => 0, 'admin_suspended' => 1, 'offline' => 0, 'suspended' => 1, 'past_due' => 1, 'active' => 2, 'trial' => 1])
            ->where('dashboard.new_this_week', 1)
            ->where('dashboard.published', 1)
            ->where('dashboard.unpublished', 6)
            ->where('dashboard.mrr_cents', 3 * config('qmenu.billing.price_cents')));
    }

    public function test_list_searches_by_name_slug_and_nif_and_filters_by_state(): void
    {
        $this->restaurant('tasca-do-ze');
        $this->restaurant('cafe-aurora', ['admin_suspended_at' => now()], nif: '508123456');
        $this->restaurant('pizzaria', ['is_active' => true]);

        $names = fn (string $query) => collect($this->asAdmin()->get("/admin/restaurantes?{$query}")->viewData('page')['props']['restaurants']['data'])->pluck('slug')->sort()->values()->all();

        $this->assertSame(['tasca-do-ze'], $names('q=tasca'));
        $this->assertSame(['cafe-aurora'], $names('q=508123456'));
        $this->assertSame(['cafe-aurora'], $names('state=admin_suspended'));
        $this->assertSame(['pizzaria'], $names('published=1'));
        $this->assertSame(['cafe-aurora', 'tasca-do-ze'], $names('published=0'));

        $this->asAdmin()->get('/admin/restaurantes')->assertInertia(fn (Assert $page) => $page
            ->component('admin/Restaurants')
            ->where('restaurants.per_page', 50)
            ->where('restaurants.data.0.owner.email', 'pizzaria@x.pt')
            ->where('restaurants.data.0.state_label', 'Grátis'));
    }

    public function test_restaurant_page_shows_team_billing_invoices_and_admin_history(): void
    {
        $r = $this->restaurant('tasca-do-ze');
        $owner = $r->users()->first();
        AdminLog::record($this->admin, 'restaurant.suspend', $r, reason: 'Teste');

        $this->asAdmin()->get("/admin/restaurantes/{$r->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/Restaurant')
            ->where('restaurant.name', 'Tasca do ze')
            ->where('restaurant.team.0.email', $owner->email)
            ->where('restaurant.team.0.role', 'owner')
            ->where('restaurant.state', 'trial')
            ->where('restaurant.actions.0.label', 'Suspendeu')
            ->where('restaurant.actions.0.reason', 'Teste')
            ->where('restaurant.no_owner_with_access', false));

        $owner->forceFill(['blocked_at' => now()])->save();
        $this->asAdmin()->get("/admin/restaurantes/{$r->id}")->assertInertia(fn (Assert $page) => $page->where('restaurant.no_owner_with_access', true));
    }

    public function test_log_lists_actions_newest_first(): void
    {
        $r = $this->restaurant('tasca-do-ze');
        AdminLog::record($this->admin, 'restaurant.suspend', $r, reason: 'Primeiro');
        AdminLog::record($this->admin, 'restaurant.reactivate', $r);

        $this->asAdmin()->get('/admin/registo')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/Log')
            ->where('actions.data.0.label', 'Reativou')
            ->where('actions.data.1.reason', 'Primeiro')
            ->where('actions.data.0.restaurant.name', 'Tasca do ze'));
    }
}
