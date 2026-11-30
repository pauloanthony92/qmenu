<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_leads_to_the_panel()
    {
        $response = $this->get('/');

        $response->assertRedirect('/pedidos/sala');
    }
}
