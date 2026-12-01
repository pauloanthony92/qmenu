<?php

namespace Tests\Feature\Auth;

use App\Admin\Invitations;
use App\Mail\InvitationMail;
use App\Models\DemoRequest;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesInvitations;
use Tests\TestCase;

/** O registo só abre com um convite enviado pela QMenu. */
class InvitationRegistrationTest extends TestCase
{
    use CreatesInvitations, RefreshDatabase;

    public function test_register_without_invitation_shows_invite_only_page(): void
    {
        config(['qmenu.public_url' => 'https://qmenu.pt']);

        $this->get('/register')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('auth/InviteOnly')
            ->where('publicUrl', 'https://qmenu.pt')
            ->where('reason', null));

        $this->post('/register', ['name' => 'Zé', 'email' => 'ze@tasca.pt', 'password' => 'palavra-passe'])
            ->assertSessionHasErrors(['convite' => 'Precisa de um convite para criar conta.']);
        $this->assertSame(0, User::count());
    }

    public function test_valid_invitation_opens_register_with_locked_email(): void
    {
        $token = $this->inviteToken('ana@tasca.pt');

        $this->get('/register?convite='.$token)->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('auth/Register')
            ->where('invitation.email', 'ana@tasca.pt')
            ->where('invitation.token', $token));
    }

    public function test_registration_uses_invitation_email_and_consumes_it(): void
    {
        $token = $this->inviteToken('ana@tasca.pt');

        $this->post('/register', ['convite' => $token, 'name' => 'Ana', 'email' => 'outro@x.pt', 'password' => 'palavra-passe'])
            ->assertRedirect('/registo/restaurante');

        $user = User::sole();
        $this->assertSame('ana@tasca.pt', $user->email);
        $inv = Invitation::sole();
        $this->assertNotNull($inv->accepted_at);
        $this->assertSame($user->id, $inv->user_id);

        auth()->logout();
        $this->post('/register', ['convite' => $token, 'name' => 'Outra', 'email' => 'x@x.pt', 'password' => 'palavra-passe'])
            ->assertSessionHasErrors('convite');
        $this->assertSame(1, User::count());
    }

    public function test_expired_or_cancelled_invitation_is_explained(): void
    {
        $expired = $this->inviteToken('a@x.pt');
        Invitation::where('email', 'a@x.pt')->update(['expires_at' => now()->subMinute()]);
        $cancelled = $this->inviteToken('b@x.pt');
        Invitation::where('email', 'b@x.pt')->update(['cancelled_at' => now()]);

        foreach ([$expired, $cancelled, 'token-que-nao-existe'] as $token) {
            $this->get('/register?convite='.$token)->assertOk()->assertInertia(fn (Assert $p) => $p
                ->component('auth/InviteOnly')
                ->where('reason', 'Este convite já não é válido. Peça um novo à QMenu.'));
        }
    }

    public function test_send_cancels_previous_pending_and_rejects_existing_accounts(): void
    {
        Mail::fake();
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();
        $demo = DemoRequest::create(['name' => 'Ana', 'restaurant' => 'Tasca', 'email' => 'ana@tasca.pt', 'phone' => '912345678', 'city' => 'Porto', 'tables' => 'ate_10']);

        Invitations::send($admin, ' Ana@Tasca.pt ');
        Invitations::send($admin, 'ana@tasca.pt', $demo);

        $this->assertSame(1, Invitation::whereNull('cancelled_at')->count());
        $this->assertSame(1, Invitation::whereNotNull('cancelled_at')->count());
        $this->assertSame('convidado', $demo->fresh()->status);
        Mail::assertQueued(InvitationMail::class, 2);

        try {
            Invitations::send($admin, $admin->email);
            $this->fail('Devia recusar um email com conta.');
        } catch (ValidationException $e) {
            $this->assertSame('Esta pessoa já tem conta na QMenu.', $e->errors()['email'][0]);
        }
    }

    public function test_invite_command_prints_link(): void
    {
        Mail::fake();

        $this->artisan('qmenu:convite', ['email' => 'ana@tasca.pt'])
            ->expectsOutputToContain('/register?convite=')
            ->assertExitCode(0);
        $this->assertSame(1, Invitation::count());
    }
}
