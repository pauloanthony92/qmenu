<?php

namespace Tests\Feature;

use App\Jobs\PurgeSiteCache;
use App\Models\Dish;
use App\Models\Restaurant;
use App\Support\PreviewToken;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicSiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'qmenu.root_domain' => 'qmenu.pt',
            'qmenu.site_url_template' => 'https://{slug}.qmenu.pt',
            'qmenu.web_internal_url' => null,
        ]);
        Storage::fake('public');
        // Domingo, 20:30 em Lisboa: a Taberna está aberta (19:00–23:00).
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-29 20:30', 'Europe/Lisbon'));
        $this->seed(DemoRestaurantsSeeder::class);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_resolves_a_restaurant_by_its_qmenu_subdomain(): void
    {
        $this->getJson('/api/public/v1/sites/taberna.qmenu.pt')
            ->assertOk()
            ->assertHeader('ETag')
            ->assertJsonPath('restaurant.name', 'Taberna do Largo')
            ->assertJsonPath('restaurant.template', 'moderno')
            ->assertJsonPath('restaurant.service', 'mesa')
            ->assertJsonPath('hours.is_open', true)
            ->assertJsonPath('hours.closes_at', '23:00')
            ->assertJsonPath('ordering.enabled', true)
            ->assertJsonPath('canonical_url', 'https://taberna.qmenu.pt')
            ->assertJsonPath('menu.categories.0.slug', 'pratos')
            ->assertJsonPath('menu.categories.0.dishes.0.price_cents', 1850)
            ->assertJsonPath('menu.categories.0.dishes.0.option_groups.0.options.2.extra_cents', 150);
    }

    public function test_ignores_port_and_letter_case_in_the_host(): void
    {
        $this->getJson('/api/public/v1/sites/Aurora.QMENU.pt:443')
            ->assertOk()
            ->assertJsonPath('restaurant.template', 'minimal')
            ->assertJsonPath('restaurant.service', 'balcao');
    }

    public function test_resolves_a_custom_domain_and_uses_it_as_canonical_url(): void
    {
        $taberna = Restaurant::where('slug', 'taberna')->first();
        $taberna->domains()->create(['host' => 'tabernadolargo.pt', 'is_primary' => true]);

        $this->getJson('/api/public/v1/sites/www.tabernadolargo.pt')
            ->assertOk()
            ->assertJsonPath('restaurant.slug', 'taberna')
            ->assertJsonPath('canonical_url', 'https://tabernadolargo.pt');

        $this->getJson('/api/public/v1/sites/taberna.qmenu.pt')
            ->assertJsonPath('canonical_url', 'https://tabernadolargo.pt');
    }

    public function test_returns_404_for_unknown_inactive_or_nested_hosts(): void
    {
        $this->getJson('/api/public/v1/sites/naoexiste.qmenu.pt')->assertNotFound()->assertJsonStructure(['message']);
        $this->getJson('/api/public/v1/sites/a.taberna.qmenu.pt')->assertNotFound();
        $this->getJson('/api/public/v1/sites/outro-dominio.pt')->assertNotFound();

        Restaurant::where('slug', 'taberna')->update(['is_active' => false]);
        $this->getJson('/api/public/v1/sites/taberna.qmenu.pt')->assertNotFound();
    }

    public function test_returns_304_when_the_menu_has_not_changed(): void
    {
        $etag = $this->getJson('/api/public/v1/sites/taberna.qmenu.pt')->headers->get('ETag');

        $this->getJson('/api/public/v1/sites/taberna.qmenu.pt', ['If-None-Match' => $etag])->assertStatus(304);

        Dish::where('price_cents', 1850)->first()->update(['price_cents' => 1900]);
        $this->getJson('/api/public/v1/sites/taberna.qmenu.pt', ['If-None-Match' => $etag])->assertOk();
    }

    public function test_only_sends_translations_that_exist(): void
    {
        $dishes = $this->getJson('/api/public/v1/sites/taberna.qmenu.pt')->json('menu.categories.0.dishes');

        $this->assertSame(['pt' => 'Polvo à lagareiro', 'en' => 'Roasted octopus'], $dishes[0]['name']);
        $this->assertSame(['pt' => 'Bacalhau à Brás'], $dishes[1]['name']);
    }

    public function test_keeps_sold_out_dishes_but_hides_invisible_ones_and_empty_categories(): void
    {
        $response = $this->getJson('/api/public/v1/sites/taberna.qmenu.pt');
        $this->assertTrue($response->json('menu.categories.0.dishes.2.sold_out'));

        Dish::whereJsonContains('name->pt', 'Vinho verde · copo')->update(['is_visible' => false]);
        $slugs = collect($this->getJson('/api/public/v1/sites/taberna.qmenu.pt')->json('menu.categories'))->pluck('slug');

        $this->assertNotContains('vinhos', $slugs);
    }

    public function test_ordering_is_disabled_outside_opening_hours(): void
    {
        // Segunda-feira: a Taberna está fechada; abre terça às 12:00.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 13:00', 'Europe/Lisbon'));

        $this->getJson('/api/public/v1/sites/taberna.qmenu.pt')
            ->assertJsonPath('hours.is_open', false)
            ->assertJsonPath('hours.next_opening', ['weekday' => 2, 'time' => '12:00', 'is_today' => false])
            ->assertJsonPath('ordering.enabled', false);
    }

    public function test_changing_the_menu_bumps_the_version_and_purges_the_site_cache(): void
    {
        Queue::fake();
        $taberna = Restaurant::where('slug', 'taberna')->first();
        $before = $taberna->menu_version;

        Dish::where('restaurant_id', $taberna->id)->first()->update(['sold_out' => true]);

        $this->assertSame($before + 1, $taberna->fresh()->menu_version);
        Queue::assertPushed(PurgeSiteCache::class, fn ($job) => $job->restaurantId === $taberna->id);
    }

    public function test_purge_job_tells_astro_every_host_of_the_restaurant(): void
    {
        config(['qmenu.web_internal_url' => 'http://web.railway.internal:4321', 'qmenu.internal_secret' => 'segredo']);
        Http::fake(['web.railway.internal:4321/*' => Http::response(['purged' => 2])]);
        $taberna = Restaurant::where('slug', 'taberna')->first();
        $taberna->domains()->create(['host' => 'tabernadolargo.pt', 'is_primary' => true]);

        (new PurgeSiteCache($taberna->id))->handle();

        Http::assertSent(fn ($request) => $request->url() === 'http://web.railway.internal:4321/api/internal/cache-purge'
            && $request->hasHeader('Authorization', 'Bearer segredo')
            && $request['hosts'] === ['taberna.qmenu.pt', 'tabernadolargo.pt']);
    }

    public function test_unpublished_site_is_not_found_without_preview(): void
    {
        Restaurant::where('slug', 'taberna')->update(['is_active' => false]);

        $this->getJson('/api/public/v1/sites/taberna.qmenu.pt')->assertNotFound();
    }

    public function test_preview_token_shows_the_unpublished_site_without_ordering(): void
    {
        $taberna = Restaurant::where('slug', 'taberna')->first();
        $taberna->update(['is_active' => false]);
        $token = PreviewToken::for($taberna);

        $this->getJson("/api/public/v1/sites/taberna.qmenu.pt?preview={$token}")
            ->assertOk()
            ->assertJsonPath('restaurant.name', 'Taberna do Largo')
            ->assertJsonPath('preview', true)
            ->assertJsonPath('ordering.enabled', false);
        $this->assertStringEndsWith("?preview={$token}", $taberna->previewUrl());
    }

    public function test_wrong_preview_token_is_not_found(): void
    {
        Restaurant::where('slug', 'taberna')->update(['is_active' => false]);

        $this->getJson('/api/public/v1/sites/taberna.qmenu.pt?preview=nada')->assertNotFound();
    }

    public function test_preview_token_of_one_restaurant_does_not_open_another(): void
    {
        Restaurant::where('slug', 'taberna')->update(['is_active' => false]);
        $auroraToken = PreviewToken::for(Restaurant::where('slug', 'aurora')->first());

        $this->getJson("/api/public/v1/sites/taberna.qmenu.pt?preview={$auroraToken}")->assertNotFound();
    }
}
