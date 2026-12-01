<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\User;
use App\Models\WhatsappContact;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Painel "Clientes WhatsApp": lista, exportação, cancelamentos e apagar. */
class WhatsappContactsPanelTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $taberna;

    private Restaurant $aurora;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null]);
        Storage::fake('public');
        $this->seed(DemoRestaurantsSeeder::class);
        $this->taberna = Restaurant::where('slug', 'taberna')->first();
        $this->aurora = Restaurant::where('slug', 'aurora')->first();
    }

    private function member(string $role = 'owner'): User
    {
        $user = User::factory()->create();
        $user->restaurants()->attach($this->taberna->id, ['role' => $role]);

        return $user;
    }

    private function contact(Restaurant $r, string $phone, ?string $unsubscribed = null, int $daysAgo = 0): WhatsappContact
    {
        return WhatsappContact::create([
            'restaurant_id' => $r->id, 'phone' => $phone, 'consent_text' => 'Aceito…', 'consented_at' => now()->subDays($daysAgo),
            'unsubscribed_at' => $unsubscribed, 'table_label' => '7', 'locale' => 'pt',
        ]);
    }

    public function test_lists_only_this_restaurant_newest_first_with_counts(): void
    {
        $this->contact($this->taberna, '+351911111111', daysAgo: 3);
        $this->contact($this->taberna, '+351922222222', daysAgo: 1);
        $this->contact($this->taberna, '+351933333333', now()->toDateTimeString(), 2);
        $this->contact($this->aurora, '+351944444444');

        $this->actingAs($this->member())->get('/clientes-whatsapp')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('restaurant/WhatsappContacts')
            ->has('contacts', 3)
            ->where('contacts.0.phone', '+351922222222')
            ->where('counts.active', 2)
            ->where('counts.unsubscribed', 1));
    }

    public function test_exports_only_active_contacts_as_csv(): void
    {
        $this->contact($this->taberna, '+351911111111');
        $this->contact($this->taberna, '+351933333333', now()->toDateTimeString());
        $this->contact($this->aurora, '+351944444444');

        $res = $this->actingAs($this->member('manager'))->get('/clientes-whatsapp/exportar')->assertOk();
        $this->assertStringContainsString('text/csv', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('clientes-whatsapp-taberna-', $res->headers->get('Content-Disposition'));
        $csv = $res->streamedContent();
        $this->assertStringStartsWith("numero,aceitou_em,mesa,idioma\n", ltrim($csv, "\u{FEFF}"));
        $this->assertStringContainsString("'+351911111111", $csv); // o + não vira fórmula nem número no Excel
        $this->assertStringNotContainsString('+351933333333', $csv);
        $this->assertStringNotContainsString('+351944444444', $csv);
    }

    public function test_marks_unsubscribed_and_deletes(): void
    {
        $owner = $this->member();
        $c = $this->contact($this->taberna, '+351911111111');

        $this->actingAs($owner)->post("/clientes-whatsapp/{$c->id}/cancelou")->assertSessionHas('success');
        $this->assertNotNull($c->fresh()->unsubscribed_at);

        $this->actingAs($owner)->delete("/clientes-whatsapp/{$c->id}")->assertSessionHas('success');
        $this->assertNull($c->fresh());
    }

    public function test_kitchen_is_forbidden_and_other_restaurants_contacts_are_not_found(): void
    {
        $kitchen = $this->member('kitchen');
        $this->actingAs($kitchen)->get('/clientes-whatsapp')->assertForbidden();
        $this->actingAs($kitchen)->get('/clientes-whatsapp/exportar')->assertForbidden();

        $other = $this->contact($this->aurora, '+351944444444');
        $owner = $this->member();
        $this->actingAs($owner)->post("/clientes-whatsapp/{$other->id}/cancelou")->assertNotFound();
        $this->actingAs($owner)->delete("/clientes-whatsapp/{$other->id}")->assertNotFound();
        $this->assertNull($other->fresh()->unsubscribed_at);
    }
}
