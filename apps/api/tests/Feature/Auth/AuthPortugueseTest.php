<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesInvitations;
use Tests\TestCase;

/** Os ecrãs de acesso e as mensagens de erro em português de Portugal. */
class AuthPortugueseTest extends TestCase
{
    use CreatesInvitations, RefreshDatabase;

    public function test_wrong_password_is_explained_in_portuguese(): void
    {
        User::factory()->create(['email' => 'ze@tasca.pt']);

        $this->post('/login', ['email' => 'ze@tasca.pt', 'password' => 'errada'])
            ->assertSessionHasErrors(['email' => 'Email ou palavra-passe incorretos.']);
    }

    public function test_validation_messages_are_in_portuguese(): void
    {
        $this->post('/register', ['convite' => $this->inviteToken('ze@tasca.pt'), 'name' => '', 'password' => 'curta'])
            ->assertSessionHasErrors([
                'name' => 'Indique o seu nome.',
                'password' => 'A palavra-passe tem de ter pelo menos 8 caracteres.',
            ]);
    }

    public function test_registration_no_longer_asks_to_repeat_the_password(): void
    {
        $this->post('/register', ['convite' => $this->inviteToken('ze@tasca.pt'), 'name' => 'Zé', 'email' => 'ze@tasca.pt', 'password' => 'palavra-passe-1'])
            ->assertRedirect('/registo/restaurante');
    }

    public function test_taken_email_is_explained(): void
    {
        User::factory()->create(['email' => 'ze@tasca.pt']);

        $this->post('/register', ['convite' => $this->inviteToken('ze@tasca.pt'), 'name' => 'Zé', 'email' => 'ze@tasca.pt', 'password' => 'palavra-passe-1'])
            ->assertSessionHasErrors(['convite' => 'Já existe uma conta com este email. Entre ou recupere a palavra-passe.']);
    }
}
