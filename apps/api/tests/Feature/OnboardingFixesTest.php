<?php

namespace Tests\Feature;

use App\Actions\CreateRestaurant;
use App\Models\Restaurant;
use App\Models\User;
use App\Notifications\VerifyEmailPt;
use App\Support\OnboardingProgress;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Correções da revisão final do registo guiado. */
class OnboardingFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Restaurant $r;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null, 'qmenu.payments' => 'stripe']);
        Storage::fake('public');
        $this->owner = User::factory()->unverified()->create();
        $this->actingAs($this->owner);
        $this->r = app(CreateRestaurant::class)->handle($this->owner, [
            'name' => 'Tasca do Zé', 'service_mode' => 'mesa', 'slug' => 'tasca-do-ze', 'nif' => '503504564', 'locales' => ['pt'],
            'hours' => [['weekday' => 2, 'opens' => '12:00', 'closes' => '15:00']],
        ]);
    }

    public function test_menu_editor_marks_sample_dishes_and_the_blocker_names_them(): void
    {
        $this->get('/menu')->assertInertia(fn (Assert $page) => $page->where('categories.0.dishes.0.is_sample', true));

        $blocker = collect(OnboardingProgress::for($this->r, $this->owner)['blockers'])->first(fn ($b) => str_starts_with($b, 'Substitua'));
        $this->assertStringContainsString('Pão e azeitonas', $blocker);
        $this->assertStringContainsString('Bitoque', $blocker);
    }

    public function test_saving_a_sample_dish_drops_the_sample_description(): void
    {
        $dish = $this->r->dishes()->first();

        $this->put("/menu/pratos/{$dish->id}", [
            'category_id' => $dish->category_id, 'name' => ['pt' => 'Pão caseiro'], 'description' => $dish->description, 'price' => '2,50',
            'tag' => null, 'allergens' => [], 'sold_out' => false, 'is_visible' => true, 'option_groups' => [],
        ])->assertSessionHasNoErrors();

        $this->assertNull($dish->fresh()->description);
        $this->assertFalse($dish->fresh()->is_sample);
    }

    public function test_hidden_dishes_do_not_count_for_the_menu_step(): void
    {
        $this->r->dishes()->update(['is_sample' => false, 'is_visible' => false]);

        $this->assertFalse(collect(OnboardingProgress::for($this->r, $this->owner)['steps'])->firstWhere('key', 'menu')['done']);
    }

    public function test_panel_knows_the_email_is_unconfirmed_and_confirming_says_so(): void
    {
        $this->get('/pedidos/sala')->assertInertia(fn (Assert $page) => $page->where('auth.email_verified', false));

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $this->owner->id, 'hash' => sha1($this->owner->email)]);
        $this->get($url)->assertSessionHas('success', 'Email confirmado. Já pode publicar o seu menu.');

        $this->post('/email/verification-notification');
        $this->get('/pedidos/sala')->assertInertia(fn (Assert $page) => $page->where('auth.email_verified', true));
    }

    public function test_resending_the_confirmation_shows_a_message(): void
    {
        Notification::fake();

        $this->post('/email/verification-notification')->assertSessionHas('success', 'Enviámos de novo o email de confirmação para '.$this->owner->email.'.');
        Notification::assertSentTo($this->owner, VerifyEmailPt::class);
    }

    public function test_confirmation_email_is_queued_so_a_mail_failure_never_breaks_registration(): void
    {
        $this->assertInstanceOf(ShouldQueue::class, new VerifyEmailPt);
    }

    public function test_images_with_huge_dimensions_are_refused_before_decoding(): void
    {
        $owner = User::factory()->create();
        $owner->restaurants()->attach($this->r->id, ['role' => 'owner']);

        $this->actingAs($owner)->post('/aparencia/capa', ['image' => UploadedFile::fake()->createWithContent('enorme.png', $this->pngHeader(20000, 20000))])
            ->assertSessionHasErrors(['image' => 'Esta imagem é demasiado grande (20000 × 20000). Use uma até 40 megapíxeis.']);
    }

    public function test_unpublish_requires_confirmation(): void
    {
        $this->r->update(['is_active' => true]);
        $owner = User::factory()->create();
        $owner->restaurants()->attach($this->r->id, ['role' => 'owner']);

        $this->actingAs($owner)->post('/despublicar')->assertSessionHasErrors('confirm');
        $this->assertTrue($this->r->fresh()->is_active);

        $this->actingAs($owner)->post('/despublicar', ['confirm' => 'sim'])->assertSessionHas('success');
        $this->assertFalse($this->r->fresh()->is_active);
    }

    /** Cabeçalho PNG válido (só IHDR) com as dimensões pedidas: getimagesize lê-o sem descodificar. */
    private function pngHeader(int $w, int $h): string
    {
        $ihdr = pack('NNCCCCC', $w, $h, 8, 6, 0, 0, 0);
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', $ihdr).$chunk('IDAT', gzcompress(str_repeat("\0", 16))).$chunk('IEND', '');
    }
}
