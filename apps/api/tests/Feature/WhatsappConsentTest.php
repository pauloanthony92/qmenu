<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\WhatsappContact;
use App\Support\PhoneNumber;
use App\Support\TableToken;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** O cliente lê o QR da mesa e aceita (ou não) receber promoções por WhatsApp. */
class WhatsappConsentTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $taberna;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null]);
        Storage::fake('public');
        $this->seed(DemoRestaurantsSeeder::class);
        $this->taberna = Restaurant::where('slug', 'taberna')->first();
        $this->taberna->update(['whatsapp_optin' => true]);
    }

    private function body(array $over = []): array
    {
        $table = $this->taberna->tables()->where('label', '7')->first();

        return array_replace_recursive([
            'table' => ['label' => '7', 'token' => TableToken::for($table)],
            'country' => '+351',
            'number' => '912 345 678',
            'consent' => true,
            'locale' => 'pt',
        ], $over);
    }

    private function send(array $body)
    {
        return $this->postJson('/api/public/v1/sites/taberna.qmenu.pt/whatsapp', $body);
    }

    public function test_saves_the_number_with_the_exact_consent_text(): void
    {
        $this->send($this->body())->assertCreated()->assertJson(['ok' => true]);

        $c = WhatsappContact::sole();
        $this->assertSame($this->taberna->id, $c->restaurant_id);
        $this->assertSame('+351912345678', $c->phone);
        $this->assertSame('Aceito receber promoções de Taberna do Largo por WhatsApp. Pode cancelar quando quiser.', $c->consent_text);
        $this->assertSame('7', $c->table_label);
        $this->assertNull($c->unsubscribed_at);

        $this->send($this->body(['locale' => 'en', 'country' => '+44', 'number' => '7700 900123']))->assertCreated();
        $this->assertSame('I agree to receive promotions from Taberna do Largo on WhatsApp. I can cancel at any time.', WhatsappContact::where('phone', '+447700900123')->value('consent_text'));
    }

    public function test_same_number_written_differently_is_one_contact_and_is_reactivated(): void
    {
        $this->send($this->body())->assertCreated();
        WhatsappContact::sole()->update(['unsubscribed_at' => now()]);

        $this->send($this->body(['country' => '351', 'number' => '(912) 345-678']))->assertCreated();
        $this->send($this->body(['country' => '+351', 'number' => '00351 912345678']))->assertCreated();

        $c = WhatsappContact::sole();
        $this->assertNull($c->unsubscribed_at);
    }

    public function test_refuses_without_consent_bad_number_bad_qr_or_when_the_restaurant_does_not_ask(): void
    {
        $this->send($this->body(['consent' => false]))->assertStatus(422)->assertJsonPath('errors.consent.0', 'Tem de aceitar para receber promoções.');
        $this->send($this->body(['number' => '12']))->assertStatus(422)->assertJsonPath('errors.number.0', 'Indique um número de telemóvel válido.');
        $this->send($this->body(['number' => 'abc']))->assertStatus(422);
        $this->send($this->body(['table' => ['token' => 'errado']]))->assertNotFound();

        $this->taberna->update(['whatsapp_optin' => false]);
        $this->send($this->body())->assertStatus(409);

        $this->assertSame(0, WhatsappContact::count());
    }

    public function test_has_its_own_rate_limit_so_orders_are_not_affected(): void
    {
        config(['qmenu.internal_secret' => 'segredo']);
        $h = ['X-QMenu-Internal' => 'segredo', 'X-QMenu-Client-IP' => '9.9.9.9'];
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/public/v1/sites/taberna.qmenu.pt/whatsapp', $this->body(['consent' => false]), $h)->assertStatus(422);
        }
        $this->postJson('/api/public/v1/sites/taberna.qmenu.pt/whatsapp', $this->body(), $h)->assertStatus(429);

        // Os pedidos à mesa do mesmo IP continuam a passar.
        $this->postJson('/api/public/v1/sites/taberna.qmenu.pt/orders', ['items' => []], $h)->assertStatus(422);
    }

    public function test_phone_normalisation(): void
    {
        $this->assertSame('+351912345678', PhoneNumber::e164('+351', '912 345 678'));
        $this->assertSame('+351912345678', PhoneNumber::e164('351', '00351912345678'));
        $this->assertSame('+351912345678', PhoneNumber::e164('+351', '+351 912 345 678'));
        $this->assertSame('+447700900123', PhoneNumber::e164('+44', '07700 900123'));
        $this->assertSame('+351912345678', PhoneNumber::e164('+351', '351 912 345 678')); // indicativo escrito sem +
        $this->assertNull(PhoneNumber::e164('+351', '91234567'));   // falta um dígito
        $this->assertNull(PhoneNumber::e164('+351', '212345678'));  // fixo: não tem WhatsApp
        $this->assertNull(PhoneNumber::e164('+351', '123'));
        $this->assertNull(PhoneNumber::e164('+9999', '912345678'));
    }
}
