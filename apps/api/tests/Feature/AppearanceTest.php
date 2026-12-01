<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AppearanceTest extends TestCase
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

    public function test_saves_template_colours_and_tagline(): void
    {
        $owner = $this->member();
        $before = $this->taberna->menu_version;

        $this->actingAs($owner)->get('/aparencia')
            ->assertInertia(fn (Assert $page) => $page->component('restaurant/Appearance')->where('appearance.template', 'moderno')->has('appearance.preview_url'));

        $this->actingAs($owner)->put('/aparencia', [
            'template' => 'minimal',
            'brand_primary' => '#123456',
            'brand_accent' => '#AA5500',
            'tagline' => ['pt' => 'Petiscos e vinho', 'en' => 'Small plates and wine'],
        ])->assertSessionHas('success', 'Aparência guardada.');

        $r = $this->taberna->fresh();
        $this->assertSame('minimal', $r->template->value);
        $this->assertSame('#123456', $r->brand_primary);
        $this->assertSame(['pt' => 'Petiscos e vinho', 'en' => 'Small plates and wine'], $r->tagline);
        $this->assertNotNull($r->appearance_saved_at);
        $this->assertGreaterThan($before, $r->menu_version);
    }

    public function test_uploads_logo_and_cover(): void
    {
        $owner = $this->member();

        $this->actingAs($owner)->post('/aparencia/logotipo', ['image' => UploadedFile::fake()->image('logo.png', 800, 400)])->assertSessionHas('success', 'Logótipo atualizado.');
        $this->actingAs($owner)->post('/aparencia/capa', ['image' => UploadedFile::fake()->image('capa.jpg', 2400, 1800)])->assertSessionHas('success', 'Capa atualizada.');

        $r = $this->taberna->fresh();
        Storage::disk('public')->assertExists($r->logo_path);
        Storage::disk('public')->assertExists($r->cover_path);
        $this->assertSame([512, 256], [$r->logo_width, $r->logo_height]);
        $this->assertSame([1600, 900], [$r->cover_width, $r->cover_height]);
    }

    public function test_rejects_unknown_template_and_bad_colour(): void
    {
        $this->actingAs($this->member())->put('/aparencia', ['template' => 'neon', 'brand_primary' => 'red', 'brand_accent' => '#AA5500', 'tagline' => ['pt' => '']])
            ->assertSessionHasErrors(['template', 'brand_primary']);
    }

    public function test_staff_cannot_change_the_appearance(): void
    {
        $this->actingAs($this->member('staff'))->get('/aparencia')->assertForbidden();
    }
}
