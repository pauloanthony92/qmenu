<?php

namespace Tests\Feature;

use App\Jobs\PurgeSiteCache;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\OpeningStatus;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HoursTest extends TestCase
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

    public function test_owner_replaces_the_hours_and_the_site_updates(): void
    {
        Queue::fake();
        $owner = $this->member();

        $this->actingAs($owner)->get('/horario')
            ->assertInertia(fn (Assert $page) => $page->component('settings/Hours')->has('hours', 12));

        $this->actingAs($owner)->put('/horario', ['hours' => [['weekday' => 1, 'opens' => '08:00', 'closes' => '20:00']]])
            ->assertSessionHas('success', 'Horário guardado.');

        $this->assertSame([[1, '08:00', '20:00']], $this->taberna->openingHours()->get()->map(fn ($p) => [$p->weekday, substr($p->opens, 0, 5), substr($p->closes, 0, 5)])->all());
        Queue::assertPushed(PurgeSiteCache::class);
    }

    public function test_period_past_midnight_is_accepted(): void
    {
        $this->actingAs($this->member())->put('/horario', ['hours' => [['weekday' => 5, 'opens' => '19:00', 'closes' => '01:00']]])
            ->assertSessionHasNoErrors();

        // Sexta 19:00 → sábado 01:00: aberto às 00:30 de sábado.
        $status = app(OpeningStatus::class)->for($this->taberna->fresh()->load('openingHours'), CarbonImmutable::parse('2026-12-05 00:30', 'Europe/Lisbon'));
        $this->assertTrue($status['is_open']);
    }

    public function test_more_than_two_periods_a_day_is_refused(): void
    {
        $hours = [['weekday' => 2, 'opens' => '08:00', 'closes' => '10:00'], ['weekday' => 2, 'opens' => '12:00', 'closes' => '15:00'], ['weekday' => 2, 'opens' => '19:00', 'closes' => '23:00']];

        $this->actingAs($this->member())->put('/horario', ['hours' => $hours])
            ->assertSessionHasErrors(['hours' => 'No máximo 2 períodos por dia (por exemplo, almoço e jantar).']);
        $this->assertSame(12, $this->taberna->openingHours()->count());
    }

    public function test_staff_cannot_change_the_hours(): void
    {
        $this->actingAs($this->member('staff'))->put('/horario', ['hours' => [['weekday' => 1, 'opens' => '08:00', 'closes' => '20:00']]])->assertForbidden();
    }
}
