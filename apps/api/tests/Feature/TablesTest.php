<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use App\Support\TableToken;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TablesTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $taberna;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.site_url_template' => 'https://{slug}.qmenu.pt', 'qmenu.web_internal_url' => null]);
        Storage::fake('public');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-29 20:30', 'Europe/Lisbon'));
        $this->seed(DemoRestaurantsSeeder::class);
        $this->taberna = Restaurant::where('slug', 'taberna')->first();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function owner(): User
    {
        $user = User::factory()->create();
        $user->restaurants()->attach($this->taberna->id, ['role' => 'owner']);

        return $user;
    }

    public function test_lists_tables_with_their_qr_address_and_code(): void
    {
        $this->actingAs($this->owner())->get('/mesas')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tables/Index')
                ->has('tables', 12)
                ->where('tables.0.label', '1')
                ->where('tables.0.qr_url', fn ($url) => str_starts_with($url, 'https://taberna.qmenu.pt/m/1?t='))
                ->where('tables.0.qr', fn ($qr) => str_starts_with($qr, 'data:image/svg+xml;base64,')));
    }

    public function test_staff_cannot_manage_tables(): void
    {
        $staff = User::factory()->create();
        $staff->restaurants()->attach($this->taberna->id, ['role' => 'staff']);

        $this->actingAs($staff)->get('/mesas')->assertForbidden();
    }

    public function test_adds_one_table_or_a_range_without_duplicates(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->post('/mesas', ['labels' => 'E1'])->assertSessionHas('success', 'Mesa criada.');
        $this->actingAs($owner)->post('/mesas', ['labels' => '10-15'])->assertSessionHas('success', '3 mesas criadas.'); // 10–12 já existiam
        $this->actingAs($owner)->post('/mesas', ['labels' => 'mesa grande!'])->assertSessionHasErrors('labels');

        $this->assertSame(16, $this->taberna->tables()->count());
    }

    public function test_rotating_the_qr_invalidates_the_printed_card(): void
    {
        $table = $this->taberna->tables()->where('label', '12')->first();
        $old = TableToken::for($table);

        $this->actingAs($this->owner())->post("/mesas/{$table->id}/trocar-qr")->assertSessionHas('success');

        $this->assertFalse(TableToken::valid($table->fresh(), $old));
        $this->getJson("/api/public/v1/sites/taberna.qmenu.pt/tables/12?t={$old}")->assertNotFound();
    }

    public function test_deactivated_tables_stop_taking_orders_and_renaming_changes_the_qr(): void
    {
        $table = $this->taberna->tables()->where('label', '12')->first();
        $token = TableToken::for($table);
        $owner = $this->owner();

        $this->actingAs($owner)->patch("/mesas/{$table->id}", ['is_active' => false])->assertSessionHas('success');
        $this->getJson("/api/public/v1/sites/taberna.qmenu.pt/tables/12?t={$token}")->assertNotFound();

        $this->actingAs($owner)->patch("/mesas/{$table->id}", ['is_active' => true, 'label' => 'T12'])->assertSessionHas('success');
        $this->assertSame('T12', $table->fresh()->label);
        $this->assertFalse(TableToken::valid($table->fresh(), $token));

        $this->actingAs($owner)->patch("/mesas/{$table->id}", ['label' => '11'])->assertSessionHasErrors(['label' => 'Já existe uma mesa com esse nome.']);
    }

    public function test_print_page_has_one_card_per_selected_active_table(): void
    {
        $ids = $this->taberna->tables()->whereIn('label', ['1', '2'])->pluck('id')->implode(',');

        $this->actingAs($this->owner())->get("/mesas/imprimir?mesas={$ids}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tables/Print')->has('cards', 2)->where('venue.name', 'Taberna do Largo'));
    }

    public function test_cannot_touch_other_restaurants_tables(): void
    {
        $aurora = Restaurant::where('slug', 'aurora')->first();
        $other = Table::create(['restaurant_id' => $aurora->id, 'label' => '1']);

        $this->actingAs($this->owner())->post("/mesas/{$other->id}/trocar-qr")->assertNotFound();
    }
}
