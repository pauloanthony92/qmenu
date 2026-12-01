<?php

namespace Tests\Feature;

use App\Jobs\PurgeSiteCache;
use App\Models\Dish;
use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MenuEditorTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $taberna;

    private Dish $polvo;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qmenu.root_domain' => 'qmenu.pt', 'qmenu.web_internal_url' => null]);
        Storage::fake('public');
        $this->seed(DemoRestaurantsSeeder::class);
        $this->taberna = Restaurant::where('slug', 'taberna')->first();
        $this->polvo = Dish::whereJsonContains('name->pt', 'Polvo à lagareiro')->first();
    }

    private function member(string $role, ?Restaurant $r = null): User
    {
        $user = User::factory()->create();
        $user->restaurants()->attach(($r ?? $this->taberna)->id, ['role' => $role]);

        return $user;
    }

    private function payload(array $overrides = []): array
    {
        $g = $this->polvo->optionGroups->first();

        return array_replace_recursive([
            'category_id' => $this->polvo->category_id,
            'name' => ['pt' => 'Polvo à lagareiro', 'en' => 'Roasted octopus'],
            'description' => ['pt' => 'Polvo assado no forno.', 'en' => ''],
            'price' => '19,50',
            'tag' => 'chef',
            'allergens' => ['molluscs'],
            'sold_out' => false,
            'is_visible' => true,
            'option_groups' => [[
                'id' => $g->id,
                'name' => ['pt' => 'Acompanhamento', 'en' => 'Side'],
                'required' => true,
                'options' => [
                    ['id' => $g->options[0]->id, 'name' => ['pt' => 'Batata a murro'], 'extra' => ''],
                    ['id' => null, 'name' => ['pt' => 'Arroz de grelos'], 'extra' => '2,00'],
                ],
            ]],
        ], $overrides);
    }

    public function test_the_whole_team_sees_the_menu_but_only_owners_and_managers_edit(): void
    {
        $this->actingAs($this->member('kitchen'))->get('/menu')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('menu/Index')->where('canEdit', false)->has('categories', 4)->has('allergens', 14));

        $this->actingAs($this->member('staff'))->put("/menu/pratos/{$this->polvo->id}", $this->payload())->assertForbidden();
    }

    public function test_saving_a_dish_updates_texts_price_options_and_purges_the_public_site(): void
    {
        Queue::fake();

        $this->actingAs($this->member('manager'))->put("/menu/pratos/{$this->polvo->id}", $this->payload())
            ->assertSessionHas('success', 'Guardado. O menu público atualiza em segundos.');

        $dish = $this->polvo->fresh('optionGroups.options');
        $this->assertSame(1950, $dish->price_cents);
        $this->assertSame(['pt' => 'Polvo assado no forno.'], $dish->description); // EN vazio não é guardado
        $this->assertSame(['Batata a murro', 'Arroz de grelos'], $dish->optionGroups[0]->options->pluck('name.pt')->all());
        $this->assertSame([0, 200], $dish->optionGroups[0]->options->pluck('extra_cents')->all());
        Queue::assertPushed(PurgeSiteCache::class);

        // O site público mostra logo o preço novo.
        $this->getJson('/api/public/v1/sites/taberna.qmenu.pt')->assertJsonPath('menu.categories.0.dishes.0.price_cents', 1950);
    }

    public function test_validation_messages_explain_how_to_fix_the_price_and_name(): void
    {
        $owner = $this->member('owner');

        $this->actingAs($owner)->put("/menu/pratos/{$this->polvo->id}", $this->payload(['price' => '18.5€']))
            ->assertSessionHasErrors(['price' => 'Indique o preço com vírgula, por exemplo 14,50.']);
        $this->actingAs($owner)->put("/menu/pratos/{$this->polvo->id}", $this->payload(['price' => '0']))
            ->assertSessionHasErrors(['price' => 'O preço tem de ser maior que 0,00 €.']);
        $this->actingAs($owner)->put("/menu/pratos/{$this->polvo->id}", $this->payload(['name' => ['pt' => '']]))
            ->assertSessionHasErrors(['name.pt' => 'Escreva o nome do prato em português.']);
    }

    public function test_removing_an_option_group_deletes_it(): void
    {
        $this->actingAs($this->member('owner'))->put("/menu/pratos/{$this->polvo->id}", array_merge($this->payload(), ['option_groups' => []]))->assertSessionHas('success');

        $this->assertCount(0, $this->polvo->fresh()->optionGroups);
    }

    public function test_any_team_member_can_mark_a_dish_sold_out(): void
    {
        $this->actingAs($this->member('kitchen'))->post("/menu/pratos/{$this->polvo->id}/esgotado", ['sold_out' => true])
            ->assertSessionHas('success', 'Polvo à lagareiro marcado como esgotado. Já não se pode pedir.');

        $this->assertTrue($this->polvo->fresh()->sold_out);
    }

    public function test_new_dishes_stay_hidden_until_they_have_a_price(): void
    {
        $this->actingAs($this->member('owner'))->post('/menu/pratos', ['category_id' => $this->polvo->category_id, 'name' => 'Choco frito'])
            ->assertSessionHas('selected');

        $dish = Dish::whereJsonContains('name->pt', 'Choco frito')->first();
        $this->assertFalse($dish->is_visible);
        $names = collect($this->getJson('/api/public/v1/sites/taberna.qmenu.pt')->json('menu.categories.0.dishes'))->pluck('name.pt');
        $this->assertNotContains('Choco frito', $names);
    }

    public function test_photos_are_cropped_square_and_saved_as_webp(): void
    {
        $owner = $this->member('owner');

        $this->actingAs($owner)->post("/menu/pratos/{$this->polvo->id}/foto", ['photo' => UploadedFile::fake()->image('polvo.jpg', 1600, 1200)])
            ->assertSessionHas('success', 'Foto atualizada.');

        $dish = $this->polvo->fresh();
        $this->assertStringEndsWith('.webp', $dish->photo_path);
        $this->assertSame([960, 960], [$dish->photo_width, $dish->photo_height]);
        Storage::disk('public')->assertExists($dish->photo_path);

        $this->actingAs($owner)->post("/menu/pratos/{$this->polvo->id}/foto", ['photo' => UploadedFile::fake()->image('pequena.png', 200, 200)])
            ->assertSessionHasErrors(['photo' => 'A foto precisa de ter pelo menos 400 × 400 px.']);
    }

    public function test_restaurants_cannot_edit_each_others_dishes(): void
    {
        $auroraOwner = $this->member('owner', Restaurant::where('slug', 'aurora')->first());

        $this->actingAs($auroraOwner)->put("/menu/pratos/{$this->polvo->id}", $this->payload())->assertNotFound();
        $this->actingAs($auroraOwner)->post("/menu/pratos/{$this->polvo->id}/esgotado", ['sold_out' => true])->assertNotFound();
    }

    public function test_creates_and_renames_a_category(): void
    {
        $owner = $this->member('owner');
        $before = $this->taberna->fresh()->menu_version;

        $this->actingAs($owner)->post('/menu/categorias', ['name' => ['pt' => 'Petiscos', 'en' => 'Small plates']])->assertSessionHas('success', 'Categoria criada.');
        $cat = $this->taberna->categories()->where('name->pt', 'Petiscos')->first();
        $this->assertNotNull($cat);
        $this->assertSame($this->taberna->categories()->max('position'), $cat->position);

        $this->actingAs($owner)->put("/menu/categorias/{$cat->id}", ['name' => ['pt' => 'Petiscos da casa', 'en' => null]])->assertSessionHas('success');
        $this->assertSame(['pt' => 'Petiscos da casa'], $cat->fresh()->name);
        $this->assertGreaterThan($before, $this->taberna->fresh()->menu_version);

        $this->actingAs($owner)->post('/menu/categorias', ['name' => ['pt' => '']])->assertSessionHasErrors('name.pt');
    }

    public function test_reorders_categories(): void
    {
        $ids = $this->taberna->categories()->orderBy('position')->pluck('id')->reverse()->values()->all();

        $this->actingAs($this->member('owner'))->post('/menu/categorias/ordem', ['ordem' => $ids])->assertSessionHasNoErrors();

        $this->assertSame($ids, $this->taberna->categories()->orderBy('position')->pluck('id')->all());
    }

    public function test_cannot_delete_a_category_with_dishes(): void
    {
        $owner = $this->member('owner');
        $full = $this->taberna->categories()->first();

        $this->actingAs($owner)->delete("/menu/categorias/{$full->id}")
            ->assertSessionHasErrors(['category' => 'Mova ou apague os pratos antes de apagar a categoria.']);
        $this->assertNotNull($full->fresh());

        $this->actingAs($owner)->post('/menu/categorias', ['name' => ['pt' => 'Vazia']]);
        $empty = $this->taberna->categories()->where('name->pt', 'Vazia')->first();
        $this->actingAs($owner)->delete("/menu/categorias/{$empty->id}")->assertSessionHas('success', 'Categoria apagada.');
        $this->assertNull($empty->fresh());
    }

    public function test_cannot_touch_another_restaurants_category(): void
    {
        $aurora = Restaurant::where('slug', 'aurora')->first();
        $other = $aurora->categories()->first();
        $owner = $this->member('owner');

        $this->actingAs($owner)->put("/menu/categorias/{$other->id}", ['name' => ['pt' => 'X']])->assertNotFound();
        $this->actingAs($owner)->post('/menu/categorias/ordem', ['ordem' => [$other->id]])->assertSessionHasErrors('ordem.0');
        $this->actingAs($this->member('staff'))->post('/menu/categorias', ['name' => ['pt' => 'X']])->assertForbidden();
    }
}
