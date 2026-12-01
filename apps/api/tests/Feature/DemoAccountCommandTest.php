<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** qmenu:conta-demo: conta demo@qmenu.pt só com a Taberna do Largo, para apresentações. */
class DemoAccountCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_the_demo_account_with_a_new_password_and_only_the_demo_restaurant(): void
    {
        Storage::fake('public');
        (new DemoRestaurantsSeeder)->run(); // Taberna do Largo e Pastelaria Aurora
        $taberna = Restaurant::where('slug', 'taberna')->sole();

        $this->assertSame(0, Artisan::call('qmenu:conta-demo'));
        $out = Artisan::output();
        preg_match('/Palavra-passe: (\S+)/', $out, $m);
        $this->assertNotEmpty($m[1] ?? null, $out);

        $user = User::where('email', 'demo@qmenu.pt')->sole();
        $this->assertTrue(Hash::check($m[1], $user->password));
        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse((bool) $user->is_super_admin);
        $this->assertSame([$taberna->id], $user->restaurants()->pluck('restaurants.id')->all());

        // Correr outra vez muda a palavra-passe e não duplica nada.
        Artisan::call('qmenu:conta-demo');
        preg_match('/Palavra-passe: (\S+)/', Artisan::output(), $m2);
        $this->assertNotSame($m[1], $m2[1]);
        $this->assertSame(1, User::where('email', 'demo@qmenu.pt')->count());
    }

    public function test_refuses_without_the_demo_restaurant(): void
    {
        $this->artisan('qmenu:conta-demo')
            ->expectsOutputToContain('Ainda não existe a Taberna do Largo. Corra primeiro qmenu:demo-restaurante.')
            ->assertExitCode(1);
        $this->assertSame(0, User::count());
    }
}
