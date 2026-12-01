<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Painel "Redes e avaliações": Instagram, Facebook, TikTok, link do Google Maps e pedido de WhatsApp. */
class SocialSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $taberna;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null]);
        Storage::fake('public');
        $this->seed(DemoRestaurantsSeeder::class);
        $this->taberna = Restaurant::where('slug', 'taberna')->first();
    }

    private function member(string $role = 'owner'): User
    {
        $user = User::factory()->create();
        $user->restaurants()->attach($this->taberna->id, ['role' => $role]);

        return $user;
    }

    private function form(array $over = []): array
    {
        return array_merge(['instagram' => '', 'facebook' => '', 'tiktok' => '', 'google_maps_url' => '', 'whatsapp_optin' => false], $over);
    }

    public function test_saves_handles_from_links_or_at_names_and_the_google_link(): void
    {
        $owner = $this->member();

        $this->actingAs($owner)->get('/redes')->assertInertia(fn (Assert $p) => $p->component('restaurant/Social')->where('social.instagram', 'tabernadolargo'));

        $this->actingAs($owner)->put('/redes', $this->form([
            'instagram' => 'https://www.instagram.com/taberna.largo/',
            'facebook' => '@tabernadolargo',
            'tiktok' => 'https://www.tiktok.com/@taberna.lx?lang=pt',
            'google_maps_url' => 'https://maps.app.goo.gl/AbC123',
            'whatsapp_optin' => true,
        ]))->assertSessionHas('success', 'Redes e avaliações guardadas.');

        $r = $this->taberna->fresh();
        $this->assertSame('taberna.largo', $r->instagram);
        $this->assertSame('tabernadolargo', $r->facebook);
        $this->assertSame('taberna.lx', $r->tiktok);
        $this->assertSame('https://maps.app.goo.gl/AbC123', $r->google_maps_url);
        $this->assertTrue($r->whatsapp_optin);

        $this->actingAs($owner)->put('/redes', $this->form())->assertSessionHas('success');
        $r = $this->taberna->fresh();
        $this->assertNull($r->instagram);
        $this->assertNull($r->google_maps_url);
        $this->assertFalse($r->whatsapp_optin);
    }

    public function test_rejects_links_that_are_not_from_google_or_bad_handles(): void
    {
        $owner = $this->member();

        foreach (['https://google.com.evil.pt/maps', 'javascript:alert(1)', 'http://maps.app.goo.gl/x', 'https://example.com/maps', 'https://google.abc.pt/maps/x', 'https://maps.google.com/url?q=https://evil.com', 'https://www.google.com/maps/../url?q=https://evil.com', 'https://www.google.com/mapsevil', 'https://user@www.google.com/maps/place/X'] as $bad) {
            $this->actingAs($owner)->put('/redes', $this->form(['google_maps_url' => $bad]))
                ->assertSessionHasErrors(['google_maps_url' => 'Indique um link do Google Maps.']);
        }
        foreach (['https://www.google.com/maps/place/Taberna', 'https://g.page/taberna/review', 'https://search.google.com/local/writereview?placeid=X', 'https://www.google.pt/maps/@38.7,-9.1,17z'] as $good) {
            $this->actingAs($owner)->put('/redes', $this->form(['google_maps_url' => $good]))->assertSessionHasNoErrors();
        }

        $this->actingAs($owner)->put('/redes', $this->form(['instagram' => 'tem espaços']))
            ->assertSessionHasErrors(['instagram' => 'Indique o nome de utilizador ou o link do perfil.']);
    }

    public function test_only_owner_and_manager(): void
    {
        $this->actingAs($this->member('kitchen'))->get('/redes')->assertForbidden();
        $this->actingAs($this->member('kitchen'))->put('/redes', $this->form())->assertForbidden();
        $this->actingAs($this->member('manager'))->get('/redes')->assertOk();
    }

    public function test_public_site_exposes_social_google_and_whatsapp_flag(): void
    {
        $this->taberna->update(['tiktok' => 'taberna.lx', 'google_maps_url' => 'https://maps.app.goo.gl/AbC123', 'whatsapp_optin' => true]);

        $this->getJson('/api/public/v1/sites/taberna.qmenu.pt')->assertOk()
            ->assertJsonPath('restaurant.social.instagram', 'tabernadolargo')
            ->assertJsonPath('restaurant.social.tiktok', 'taberna.lx')
            ->assertJsonPath('restaurant.google_review_url', 'https://maps.app.goo.gl/AbC123')
            ->assertJsonPath('restaurant.whatsapp_optin', true);
    }
}
