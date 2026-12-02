<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_can_be_updated()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/settings/password')
            ->put('/settings/password', [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/password');

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    }

    public function test_correct_password_must_be_provided_to_update_password()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/settings/password')
            ->put('/settings/password', [
                'current_password' => 'wrong-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasErrors('current_password')
            ->assertRedirect('/settings/password');
    }

    public function test_new_password_is_asked_once_and_messages_are_portuguese()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from('/settings/password')->put('/settings/password', [
            'current_password' => 'errada',
            'password' => 'curta',
        ])->assertSessionHasErrors([
            'current_password' => 'A palavra-passe atual não está certa.',
            'password' => 'A palavra-passe nova tem de ter pelo menos 8 caracteres.',
        ]);

        $this->actingAs($user)->from('/settings/password')->put('/settings/password', [
            'current_password' => 'password',
            'password' => 'palavra-passe-nova',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('palavra-passe-nova', $user->fresh()->password));
    }
}
