<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\CreatesInvitations;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use CreatesInvitations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.admin_two_factor' => true]); // estes testes cobrem o segundo fator ligado
    }

    private function superAdmin(bool $confirmed = true): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_super_admin' => true])->save();
        if ($confirmed) {
            $user->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(), 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => ['aaaa-bbbb']])->save();
        }

        return $user;
    }

    private function code(User $user): string
    {
        return (new Google2FA)->getCurrentOtp($user->fresh()->two_factor_secret);
    }

    public function test_command_grants_and_removes_super_admin(): void
    {
        $user = User::factory()->create(['email' => 'ze@x.pt']);

        $this->artisan('qmenu:admin ze@x.pt')->assertSuccessful();
        $this->assertTrue($user->fresh()->is_super_admin);

        $this->artisan('qmenu:admin ze@x.pt --remover')->assertSuccessful();
        $this->assertFalse($user->fresh()->is_super_admin);

        $this->artisan('qmenu:admin ninguem@x.pt')->expectsOutput('Não existe nenhuma conta com esse email.')->assertExitCode(1);
    }

    public function test_admin_is_hidden_from_everyone_else(): void
    {
        $this->get('/admin')->assertNotFound();
        $this->post('/admin/restaurantes/1/suspender')->assertNotFound();

        $this->actingAs(User::factory()->create())->get('/admin')->assertNotFound();
        $this->actingAs(User::factory()->create())->post('/admin/restaurantes/1/suspender')->assertNotFound();
    }

    public function test_mass_assignment_never_grants_super_admin(): void
    {
        $this->post('/register', ['convite' => $this->inviteToken('ze@tasca.pt'), 'name' => 'Zé', 'email' => 'ze@tasca.pt', 'password' => 'password', 'password_confirmation' => 'password', 'is_super_admin' => 1]);
        $user = User::where('email', 'ze@tasca.pt')->first();
        $this->assertFalse((bool) $user->is_super_admin);

        $this->actingAs($user)->patch('/settings/profile', ['name' => 'Zé', 'email' => 'ze@tasca.pt', 'is_super_admin' => 1]);
        $this->assertFalse((bool) $user->fresh()->is_super_admin);
    }

    public function test_first_visit_requires_setting_up_the_second_factor(): void
    {
        $admin = $this->superAdmin(confirmed: false);

        $this->actingAs($admin)->get('/admin')->assertRedirect('/admin/2fa/configurar');
        $this->actingAs($admin)->get('/admin/2fa/configurar')->assertOk();
        $secret = $admin->fresh()->two_factor_secret;
        $this->assertNotEmpty($secret);

        $this->actingAs($admin)->post('/admin/2fa/configurar', ['code' => '000000'])->assertSessionHasErrors(['code' => 'Código inválido.']);
        $this->actingAs($admin)->post('/admin/2fa/configurar', ['code' => (new Google2FA)->getCurrentOtp($secret)])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('recovery_codes', fn ($codes) => count($codes) === 8);

        $this->assertNotNull($admin->fresh()->two_factor_confirmed_at);
        $this->actingAs($admin)->get('/admin')->assertOk();
    }

    public function test_each_session_asks_for_the_code(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get('/admin')->assertRedirect('/admin/2fa');
        $this->actingAs($admin)->post('/admin/2fa', ['code' => '000000'])->assertSessionHasErrors(['code' => 'Código inválido.']);
        $this->actingAs($admin)->post('/admin/2fa', ['code' => $this->code($admin)])->assertRedirect('/admin');
        $this->actingAs($admin)->get('/admin')->assertOk();
    }

    public function test_recovery_code_works_once(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post('/admin/2fa', ['code' => 'aaaa-bbbb'])->assertRedirect('/admin');
        $this->assertSame([], $admin->fresh()->two_factor_recovery_codes);

        $this->flushSession();
        $this->actingAs($admin)->post('/admin/2fa', ['code' => 'aaaa-bbbb'])->assertSessionHasErrors('code');
    }

    public function test_without_the_code_admin_actions_are_not_found(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post('/admin/restaurantes/1/suspender')->assertNotFound();
    }

    public function test_without_second_factor_the_super_admin_goes_straight_in(): void
    {
        config(['qmenu.admin_two_factor' => false]);
        $admin = $this->superAdmin(confirmed: false);

        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->actingAs(User::factory()->create())->get('/admin')->assertNotFound();
        $this->get('/admin')->assertNotFound();
    }
}
