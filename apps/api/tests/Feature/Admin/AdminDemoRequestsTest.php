<?php

namespace Tests\Feature\Admin;

use App\Admin\Invitations;
use App\Models\AdminAction;
use App\Models\DemoRequest;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Admin: pedidos de apresentação e convites. */
class AdminDemoRequestsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['qmenu.admin_two_factor' => false]);
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_super_admin' => true])->save();
    }

    private function demo(string $email, string $status = 'novo', int $daysAgo = 0): DemoRequest
    {
        $d = DemoRequest::create(['name' => 'Ana', 'restaurant' => 'Tasca '.$email, 'email' => $email, 'phone' => '912345678', 'city' => 'Porto', 'tables' => '11_25', 'status' => $status]);
        $d->forceFill(['created_at' => now()->subDays($daysAgo)])->save();

        return $d;
    }

    public function test_lists_requests_newest_first_and_filters_by_status(): void
    {
        $this->demo('a@x.pt', daysAgo: 3);
        $this->demo('b@x.pt', 'contactado', 2);
        $this->demo('c@x.pt', daysAgo: 1);

        $this->actingAs($this->admin)->get('/admin/pedidos')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('admin/DemoRequests')
            ->has('requests', 3)
            ->where('requests.0.email', 'c@x.pt')
            ->where('requests.0.tables', '11 a 25')
            ->where('counts.novo', 2));

        $this->actingAs($this->admin)->get('/admin/pedidos?estado=contactado')->assertInertia(fn (Assert $p) => $p
            ->has('requests', 1)
            ->where('requests.0.email', 'b@x.pt')
            ->where('filter', 'contactado'));
    }

    public function test_changes_status_and_logs_it(): void
    {
        $d = $this->demo('a@x.pt');

        $this->actingAs($this->admin)->post("/admin/pedidos/{$d->id}/estado", ['status' => 'contactado'])->assertSessionHas('success');
        $this->assertSame('contactado', $d->fresh()->status);
        $this->assertSame('demo.status', AdminAction::latest('id')->value('action'));

        $this->actingAs($this->admin)->post("/admin/pedidos/{$d->id}/estado", ['status' => 'x'])->assertSessionHasErrors('status');
    }

    public function test_invites_from_a_request(): void
    {
        $d = $this->demo('ana@tasca.pt');

        $this->actingAs($this->admin)->post("/admin/pedidos/{$d->id}/convidar")
            ->assertSessionHas('success', 'Convite enviado para ana@tasca.pt.');

        $inv = Invitation::sole();
        $this->assertSame('ana@tasca.pt', $inv->email);
        $this->assertSame($d->id, $inv->demo_request_id);
        $this->assertSame('convidado', $d->fresh()->status);
    }

    public function test_invitations_page_lists_states_and_actions_work(): void
    {
        $this->actingAs($this->admin)->post('/admin/convites', ['email' => 'nova@x.pt'])->assertSessionHas('success', 'Convite enviado para nova@x.pt.');
        $this->actingAs($this->admin)->post('/admin/convites', ['email' => 'mal'])->assertSessionHasErrors(['email' => 'Indique um email válido.']);
        $inv = Invitation::sole();

        $this->actingAs($this->admin)->get('/admin/convites')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('admin/Invitations')
            ->where('invitations.0.email', 'nova@x.pt')
            ->where('invitations.0.state', 'pendente'));

        $hash = $inv->token_hash;
        $this->actingAs($this->admin)->post("/admin/convites/{$inv->id}/reenviar")->assertSessionHas('success');
        $this->assertNotSame($hash, $inv->fresh()->token_hash);

        $this->actingAs($this->admin)->post("/admin/convites/{$inv->id}/cancelar")->assertSessionHas('success');
        $this->assertSame('cancelado', $inv->fresh()->state());

        $inv->update(['accepted_at' => now(), 'cancelled_at' => null]);
        $this->actingAs($this->admin)->post("/admin/convites/{$inv->id}/reenviar")->assertSessionHasErrors(['action' => 'Este convite já foi usado.']);
    }

    public function test_resend_never_leaves_two_valid_links_nor_revives_for_existing_accounts(): void
    {
        $first = \App\Admin\Invitations::send($this->admin, 'a@x.pt');
        $second = \App\Admin\Invitations::send($this->admin, 'a@x.pt');

        $this->actingAs($this->admin)->post("/admin/convites/{$first->id}/reenviar")->assertSessionHas('success');
        $this->assertSame(1, Invitation::where('email', 'a@x.pt')->whereNull('cancelled_at')->whereNull('accepted_at')->count());
        $this->assertSame('cancelado', $second->fresh()->state());

        User::factory()->create(['email' => 'a@x.pt']);
        $this->actingAs($this->admin)->post("/admin/convites/{$second->id}/reenviar")
            ->assertSessionHasErrors(['action' => 'Esta pessoa já tem conta na QMenu.']);
    }

    public function test_inviting_a_request_whose_email_has_an_account_shows_an_error(): void
    {
        User::factory()->create(['email' => 'ana@tasca.pt']);
        $d = $this->demo('ana@tasca.pt');

        $this->actingAs($this->admin)->post("/admin/pedidos/{$d->id}/convidar")
            ->assertSessionHas('error', 'Esta pessoa já tem conta na QMenu.');
        $this->assertSame(0, Invitation::count());
    }

    public function test_dashboard_counts_new_requests(): void
    {
        $this->demo('a@x.pt');
        $this->demo('b@x.pt', 'recusado');

        $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $p) => $p->where('dashboard.new_demo_requests', 1));
    }

    public function test_non_admins_get_404(): void
    {
        $owner = User::factory()->create();
        $d = $this->demo('a@x.pt');
        $inv = Invitations::send($this->admin, 'b@x.pt');

        $this->actingAs($owner)->get('/admin/pedidos')->assertNotFound();
        $this->actingAs($owner)->post("/admin/pedidos/{$d->id}/estado", ['status' => 'recusado'])->assertNotFound();
        $this->actingAs($owner)->post("/admin/pedidos/{$d->id}/convidar")->assertNotFound();
        $this->actingAs($owner)->get('/admin/convites')->assertNotFound();
        $this->actingAs($owner)->post('/admin/convites', ['email' => 'c@x.pt'])->assertNotFound();
        $this->actingAs($owner)->post("/admin/convites/{$inv->id}/reenviar")->assertNotFound();
        $this->actingAs($owner)->post("/admin/convites/{$inv->id}/cancelar")->assertNotFound();
        $this->assertSame('novo', $d->fresh()->status);
    }
}
