<?php

namespace Tests\Feature\Admin;

use App\Admin\AdminLog;
use App\Models\AdminAction;
use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BlockedUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_blocked_person_cannot_log_in(): void
    {
        $user = User::factory()->create(['email' => 'ze@tasca.pt']);
        $user->forceFill(['blocked_at' => now(), 'blocked_reason' => 'Fraude'])->save();

        $this->post('/login', ['email' => 'ze@tasca.pt', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Esta conta está bloqueada. Contacte a QMenu.']);
        $this->assertGuest();
    }

    public function test_open_session_ends_on_the_next_request(): void
    {
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null]);
        Storage::fake('public');
        $this->seed(DemoRestaurantsSeeder::class);
        $user = User::factory()->create();
        $user->restaurants()->attach(Restaurant::where('slug', 'taberna')->value('id'), ['role' => 'owner']);

        $this->actingAs($user)->get('/pedidos/sala')->assertOk();

        $user->forceFill(['blocked_at' => now()])->save();
        $this->actingAs($user->fresh())->get('/pedidos/sala')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_admin_log_records_who_what_and_why(): void
    {
        $admin = User::factory()->create();
        $person = User::factory()->create();

        $entry = AdminLog::record($admin, 'user.block', user: $person, reason: 'Fraude', data: ['x' => 1]);

        $this->assertInstanceOf(AdminAction::class, $entry);
        $this->assertSame([$admin->id, null, $person->id, 'user.block', 'Fraude', ['x' => 1]], [$entry->admin_id, $entry->restaurant_id, $entry->user_id, $entry->action, $entry->reason, $entry->data]);
    }
}
