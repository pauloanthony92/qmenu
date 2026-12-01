<?php

namespace Tests\Feature;

use App\Mail\DemoRequestReceived;
use App\Models\DemoRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Pedidos de apresentação enviados pela página pública (qmenu.pt). */
class DemoRequestTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $over = []): array
    {
        return array_merge([
            'name' => 'Ana Silva',
            'restaurant' => 'Tasca da Ana',
            'email' => ' Ana@Tasca.PT ',
            'phone' => '912 345 678',
            'city' => 'Porto',
            'tables' => '11_25',
            'message' => 'Queremos pedidos à mesa.',
        ], $over);
    }

    public function test_stores_a_request_and_emails_qmenu(): void
    {
        Mail::fake();
        config(['qmenu.support_email' => 'ajuda@qmenu.pt']);

        $this->postJson('/api/public/v1/demo-requests', $this->payload())->assertCreated()->assertJson(['ok' => true]);

        $r = DemoRequest::sole();
        $this->assertSame('ana@tasca.pt', $r->email);
        $this->assertSame('novo', $r->status);
        $this->assertSame('11_25', $r->tables);
        Mail::assertQueued(DemoRequestReceived::class, fn ($m) => $m->hasTo('ajuda@qmenu.pt'));
    }

    public function test_validation_messages_are_portuguese(): void
    {
        $this->postJson('/api/public/v1/demo-requests', [])->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'Indique o seu nome.')
            ->assertJsonPath('errors.email.0', 'Indique o seu email.')
            ->assertJsonPath('errors.tables.0', 'Escolha o número de mesas.');

        $this->postJson('/api/public/v1/demo-requests', $this->payload(['tables' => '99']))->assertStatus(422)
            ->assertJsonPath('errors.tables.0', 'Escolha o número de mesas.');
    }

    public function test_honeypot_pretends_success_and_saves_nothing(): void
    {
        Mail::fake();

        $this->postJson('/api/public/v1/demo-requests', $this->payload(['website' => 'http://spam.example']))->assertCreated();

        $this->assertSame(0, DemoRequest::count());
        Mail::assertNothingQueued();
    }

    public function test_rate_limited_per_client_ip(): void
    {
        Mail::fake();
        config(['qmenu.internal_secret' => 'segredo']);
        $headers = fn (string $ip) => ['X-QMenu-Internal' => 'segredo', 'X-QMenu-Client-IP' => $ip];

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/public/v1/demo-requests', $this->payload(), $headers('1.2.3.4'))->assertCreated();
        }
        $this->postJson('/api/public/v1/demo-requests', $this->payload(), $headers('1.2.3.4'))
            ->assertStatus(429)->assertJsonPath('message', 'Muitos pedidos seguidos. Tente outra vez mais tarde.');
        $this->postJson('/api/public/v1/demo-requests', $this->payload(), $headers('5.6.7.8'))->assertCreated();
    }
}
