<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get('/dashboard');
        $response->assertRedirect('/login');
    }

    public function test_authenticated_users_are_sent_to_live_orders()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get('/dashboard')->assertRedirect('/pedidos/sala');
    }
}
