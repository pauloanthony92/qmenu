<?php

namespace Tests\Feature;

use App\Actions\CreateRestaurant;
use App\Jobs\PurgeSiteCache;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\OnboardingProgress;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Restaurant $r;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.site_url_template' => 'https://{slug}.qmenu.pt', 'qmenu.web_internal_url' => null, 'qmenu.payments' => 'stripe']);
        Storage::fake('public');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 10:00', 'Europe/Lisbon'));
        $this->owner = User::factory()->unverified()->create();
        $this->actingAs($this->owner);
        $this->r = app(CreateRestaurant::class)->handle($this->owner, [
            'name' => 'Tasca do Zé', 'service_mode' => 'mesa', 'slug' => 'tasca-do-ze', 'nif' => '503504564', 'locales' => ['pt'],
            'hours' => [['weekday' => 2, 'opens' => '12:00', 'closes' => '15:00']],
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function progress(): array
    {
        return OnboardingProgress::for($this->r->fresh(), $this->owner->fresh());
    }

    private function done(string $key): bool
    {
        return collect($this->progress()['steps'])->firstWhere('key', $key)['done'];
    }

    /** Substitui os pratos de exemplo: edita 3 e apaga os outros. */
    private function replaceSampleDishes(): void
    {
        $dishes = $this->r->dishes()->get();
        foreach ($dishes->take(3) as $i => $d) {
            $this->put("/menu/pratos/{$d->id}", [
                'category_id' => $d->category_id, 'name' => ['pt' => "Prato {$i}"], 'description' => ['pt' => ''], 'price' => '9,50',
                'tag' => null, 'allergens' => [], 'sold_out' => false, 'is_visible' => true, 'option_groups' => [],
            ])->assertSessionHasNoErrors();
        }
        foreach ($dishes->slice(3) as $d) {
            $this->delete("/menu/pratos/{$d->id}")->assertSessionHas('success', 'Prato apagado.');
        }
    }

    public function test_new_restaurant_starts_with_one_step_done(): void
    {
        $p = $this->progress();

        $this->assertSame(6, $p['total']);
        $this->assertSame(1, $p['done']);
        $this->assertSame(['details', 'menu', 'appearance', 'tables', 'payments', 'publish'], array_column($p['steps'], 'key'));
        $this->assertFalse($p['can_publish']);

        $this->actingAs($this->owner)->get('/primeiros-passos')
            ->assertInertia(fn (Assert $page) => $page->component('onboarding/FirstSteps')->where('progress.done', 1));
    }

    public function test_menu_step_needs_no_sample_dishes_and_three_priced_dishes(): void
    {
        $this->assertFalse($this->done('menu'));
        $this->replaceSampleDishes();
        $this->assertTrue($this->done('menu'));
        $this->assertSame(3, $this->r->dishes()->count());
    }

    public function test_each_step_is_marked_by_its_action(): void
    {
        $this->put('/aparencia', ['template' => 'moderno', 'brand_primary' => '#173F35', 'brand_accent' => '#D97736', 'tagline' => ['pt' => 'Petiscos']]);
        $this->assertTrue($this->done('appearance'));

        $this->get('/mesas/imprimir')->assertOk();
        $this->assertTrue($this->done('tables'));

        config(['qmenu.payments' => 'stripe']); // em modo simulado, os pagamentos contam como ligados
        $this->assertFalse($this->done('payments'));
        $this->post('/pagamentos/empregado')->assertSessionHas('success');
        $this->assertTrue($this->done('payments'));
    }

    public function test_publish_is_refused_with_the_reasons(): void
    {
        $this->post('/publicar')->assertSessionHasErrors(['publish' => 'Confirme o seu email. Substitua ou apague os pratos de exemplo: Pão e azeitonas, Sopa do dia, Queijo da serra, Prato do dia, Peixe grelhado, Bitoque.']);
        $this->assertFalse($this->r->fresh()->is_active);
    }

    public function test_publishing_makes_the_site_public_and_stamps_published_at(): void
    {
        Queue::fake();
        $this->replaceSampleDishes();
        $this->owner->markEmailAsVerified();

        $this->post('/publicar')->assertRedirect('/pedidos/sala')->assertSessionHas('success', 'O seu menu está publicado em tasca-do-ze.qmenu.pt.');

        $r = $this->r->fresh();
        $this->assertTrue($r->is_active);
        $this->assertNotNull($r->published_at);
        $this->getJson('/api/public/v1/sites/tasca-do-ze.qmenu.pt')->assertOk();
        Queue::assertPushed(PurgeSiteCache::class);

        $this->post('/despublicar', ['confirm' => 'sim'])->assertSessionHas('success', 'O site saiu do ar. Pode voltar a publicar quando quiser.');
        $this->assertFalse($r->fresh()->is_active);
    }

    public function test_only_owner_or_manager_publishes(): void
    {
        $staff = User::factory()->create();
        $staff->restaurants()->attach($this->r->id, ['role' => 'staff']);

        $this->actingAs($staff)->post('/publicar')->assertForbidden();
    }

    public function test_counter_restaurants_have_no_tables_step(): void
    {
        $r = app(CreateRestaurant::class)->handle($this->owner, [
            'name' => 'Café', 'service_mode' => 'balcao', 'slug' => 'cafe-ze', 'nif' => '503504564', 'locales' => ['pt'],
            'hours' => [['weekday' => 2, 'opens' => '08:00', 'closes' => '20:00']],
        ]);

        $this->assertSame(5, OnboardingProgress::for($r, $this->owner)['total']);
    }
}
