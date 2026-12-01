<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** qmenu:demo-restaurante: cria a Taberna do Largo em qualquer ambiente e dá-a a uma conta. */
class DemoRestaurantCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_the_demo_restaurant_with_photos_and_gives_it_to_the_account(): void
    {
        Storage::fake('public');
        config(['qmenu.payments' => 'stripe', 'qmenu.invoicing' => 'live']); // também em produção
        $owner = User::factory()->create(['email' => 'paulo@qmenu.pt']);

        $this->artisan('qmenu:demo-restaurante', ['email' => 'paulo@qmenu.pt'])
            ->expectsOutputToContain('Taberna do Largo')
            ->assertExitCode(0);

        $r = Restaurant::where('slug', 'taberna')->sole();
        $this->assertTrue($r->is_active);
        $this->assertTrue($r->billing_exempt);
        $this->assertSame(12, $r->tables()->count());
        $this->assertGreaterThan(5, $r->dishes()->count());
        $this->assertNotNull($r->cover_path);
        Storage::disk('public')->assertExists($r->cover_path);
        $this->assertSame('owner', $owner->restaurants()->where('restaurants.id', $r->id)->first()->pivot->role);

        // Correr outra vez não duplica nada.
        $this->artisan('qmenu:demo-restaurante', ['email' => 'paulo@qmenu.pt'])->assertExitCode(0);
        $this->assertSame(1, Restaurant::where('slug', 'taberna')->count());
        $this->assertSame(12, $r->tables()->count());
    }

    public function test_unknown_account_is_refused(): void
    {
        $this->artisan('qmenu:demo-restaurante', ['email' => 'ninguem@x.pt'])
            ->expectsOutputToContain('Não existe nenhuma conta com esse email.')
            ->assertExitCode(1);
        $this->assertSame(0, Restaurant::count());
    }
}
