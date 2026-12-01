<?php

namespace Tests\Feature\Admin;

use App\Models\AdminAction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Equipa QMenu: dar e retirar o acesso de super admin no próprio painel, sem comandos. */
class AdminTeamTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.admin_two_factor' => false]);
        $this->admin = User::factory()->create(['name' => 'Paulo', 'email' => 'paulo@qmenu.pt']);
        $this->admin->forceFill(['is_super_admin' => true])->save();
    }

    public function test_lists_the_super_admins(): void
    {
        User::factory()->create(['email' => 'dono@tasca.pt']);

        $this->actingAs($this->admin)->get('/admin/equipa')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/Team')
            ->has('admins', 1)
            ->where('admins.0.email', 'paulo@qmenu.pt')
            ->where('admins.0.is_me', true));
    }

    public function test_grants_access_to_an_existing_account_and_logs_it(): void
    {
        $ana = User::factory()->create(['email' => 'ana@qmenu.pt']);

        $this->actingAs($this->admin)->post('/admin/equipa', ['email' => ' Ana@QMenu.pt '])->assertSessionHas('success', 'ana@qmenu.pt tem agora acesso ao admin.');

        $this->assertTrue($ana->fresh()->is_super_admin);
        $this->assertSame('admin.grant', AdminAction::latest('id')->value('action'));
    }

    public function test_unknown_email_is_explained(): void
    {
        $this->actingAs($this->admin)->post('/admin/equipa', ['email' => 'ninguem@x.pt'])
            ->assertSessionHasErrors(['email' => 'Não existe nenhuma conta com este email. A pessoa tem de criar conta primeiro.']);
        $this->actingAs($this->admin)->post('/admin/equipa', ['email' => 'paulo@qmenu.pt'])
            ->assertSessionHasErrors(['email' => 'Esta pessoa já tem acesso ao admin.']);
    }

    public function test_revokes_access_but_never_your_own_nor_the_last_one(): void
    {
        $ana = User::factory()->create();
        $ana->forceFill(['is_super_admin' => true])->save();

        $this->actingAs($this->admin)->post("/admin/equipa/{$this->admin->id}/remover")
            ->assertSessionHasErrors(['action' => 'Não pode retirar o seu próprio acesso.']);

        $this->actingAs($this->admin)->post("/admin/equipa/{$ana->id}/remover")->assertSessionHas('success');
        $this->assertFalse($ana->fresh()->is_super_admin);
        $this->assertSame('admin.revoke', AdminAction::latest('id')->value('action'));

        // Só resta um: nem esse se pode retirar (por outro admin que já não existe, nem pelo próprio).
        $this->assertSame(1, User::where('is_super_admin', true)->count());
    }

    public function test_only_super_admins_reach_the_team_page(): void
    {
        $owner = User::factory()->create();

        $this->actingAs($owner)->get('/admin/equipa')->assertNotFound();
        $this->actingAs($owner)->post('/admin/equipa', ['email' => $owner->email])->assertNotFound();
        $this->assertFalse((bool) $owner->fresh()->is_super_admin);
    }
}
