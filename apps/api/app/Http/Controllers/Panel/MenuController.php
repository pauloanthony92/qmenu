<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Allergen;
use App\Enums\DishTag;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Dish;
use App\Models\Restaurant;
use App\Support\CurrentRestaurant;
use App\Support\DishPhoto;
use App\Support\ImageRejected;
use App\Support\SampleMenu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Editor do menu: pratos, preços, textos PT/EN, alergénios, opções, fotos e esgotados. */
class MenuController extends Controller
{
    public function __construct(private CurrentRestaurant $current) {}

    /** Editar o menu: dono e gerente. Marcar esgotado: toda a equipa. */
    private function restaurant(bool $editing = true): Restaurant
    {
        $restaurant = $this->current->get();
        if ($editing) {
            abort_unless(in_array($this->current->role()?->value, ['owner', 'manager'], true), 403, 'Só o dono ou o gerente editam o menu.');
        }

        return $restaurant;
    }

    private function dishOf(Restaurant $restaurant, Dish $dish): Dish
    {
        abort_unless($dish->restaurant_id === $restaurant->id, 404);

        return $dish;
    }

    public function index(): Response
    {
        $r = $this->restaurant(editing: false);
        $r->load('categories.dishes.optionGroups.options');

        return Inertia::render('menu/Index', [
            'canEdit' => in_array($this->current->role()?->value, ['owner', 'manager'], true),
            'locales' => $r->locales,
            'allergens' => array_column(Allergen::cases(), 'value'),
            'tags' => array_column(DishTag::cases(), 'value'),
            'categories' => $r->categories->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'dishes' => $c->dishes->map(fn (Dish $d) => [
                    'id' => $d->id,
                    'category_id' => $d->category_id,
                    'is_sample' => $d->is_sample,
                    'name' => $d->name,
                    'description' => $d->description ?? ['pt' => ''],
                    'price_cents' => $d->price_cents,
                    'photo_url' => $d->photo_path ? Storage::disk('public')->url($d->photo_path) : null,
                    'tag' => $d->tag?->value,
                    'allergens' => $d->allergens ?? [],
                    'sold_out' => $d->sold_out,
                    'is_visible' => $d->is_visible,
                    'option_groups' => $d->optionGroups->map(fn ($g) => [
                        'id' => $g->id,
                        'name' => $g->name,
                        'required' => $g->required,
                        'options' => $g->options->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'extra_cents' => $o->extra_cents])->values(),
                    ])->values(),
                ])->values(),
            ])->values(),
        ]);
    }

    public function soldOut(Request $request, Dish $dish): RedirectResponse
    {
        $dish = $this->dishOf($this->restaurant(editing: false), $dish);
        $data = $request->validate(['sold_out' => ['required', 'boolean']]);
        $dish->update(['sold_out' => $data['sold_out']]);

        return back()->with('success', $dish->name['pt'].($data['sold_out'] ? ' marcado como esgotado. Já não se pode pedir.' : ' disponível outra vez.'));
    }

    public function store(Request $request): RedirectResponse
    {
        $r = $this->restaurant();
        $data = $request->validate([
            'category_id' => ['required', Rule::exists('categories', 'id')->where('restaurant_id', $r->id)],
            'name' => ['required', 'string', 'max:60'],
        ], ['name.required' => 'Escreva o nome do prato.']);

        $dish = Dish::create([
            'restaurant_id' => $r->id,
            'category_id' => $data['category_id'],
            'name' => ['pt' => $data['name']],
            'price_cents' => 0,
            'allergens' => [],
            // Fica escondido até ter preço: não aparece no menu público a 0,00 €.
            'is_visible' => false,
            'position' => (int) Dish::where('category_id', $data['category_id'])->max('position') + 1,
        ]);

        return back()->with(['success' => 'Prato criado. Indique o preço e guarde para aparecer no menu.', 'selected' => $dish->id]);
    }

    public function update(Request $request, Dish $dish): RedirectResponse
    {
        $r = $this->restaurant();
        $dish = $this->dishOf($r, $dish);
        $locales = $r->locales;

        $data = $request->validate([
            'category_id' => ['required', Rule::exists('categories', 'id')->where('restaurant_id', $r->id)],
            'name.pt' => ['required', 'string', 'max:60'],
            'name.*' => ['nullable', 'string', 'max:60'],
            'description.*' => ['nullable', 'string', 'max:140'],
            'price' => ['required', 'string', 'regex:/^\d{1,4}([.,]\d{1,2})?$/'],
            'tag' => ['nullable', Rule::enum(DishTag::class)],
            'allergens' => ['array'],
            'allergens.*' => [Rule::enum(Allergen::class)],
            'sold_out' => ['boolean'],
            'is_visible' => ['boolean'],
            'option_groups' => ['array', 'max:5'],
            'option_groups.*.id' => ['nullable', 'integer'],
            'option_groups.*.name.pt' => ['required', 'string', 'max:40'],
            'option_groups.*.name.*' => ['nullable', 'string', 'max:40'],
            'option_groups.*.required' => ['boolean'],
            'option_groups.*.options' => ['required', 'array', 'min:1', 'max:12'],
            'option_groups.*.options.*.id' => ['nullable', 'integer'],
            'option_groups.*.options.*.name.pt' => ['required', 'string', 'max:40'],
            'option_groups.*.options.*.name.*' => ['nullable', 'string', 'max:40'],
            'option_groups.*.options.*.extra' => ['nullable', 'string', 'regex:/^\d{1,3}([.,]\d{1,2})?$/'],
        ], [
            'name.pt.required' => 'Escreva o nome do prato em português.',
            'price.required' => 'Indique o preço.',
            'price.regex' => 'Indique o preço com vírgula, por exemplo 14,50.',
            'option_groups.*.name.pt.required' => 'Dê um nome a este grupo de opções.',
            'option_groups.*.options.required' => 'Um grupo de opções precisa de pelo menos uma opção.',
            'option_groups.*.options.*.name.pt.required' => 'Escreva o nome da opção.',
            'option_groups.*.options.*.extra.regex' => 'Indique o preço extra com vírgula, por exemplo 1,50.',
        ]);

        $cents = fn (?string $v) => $v === null || $v === '' ? 0 : (int) round((float) str_replace(',', '.', $v) * 100);
        $text = fn (?array $v) => collect($v ?? [])->only($locales)->map(fn ($s) => trim((string) $s))->filter()->all();

        if ($cents($data['price']) <= 0) {
            return back()->withErrors(['price' => 'O preço tem de ser maior que 0,00 €.']);
        }

        DB::transaction(function () use ($dish, $data, $cents, $text) {
            $dish->update([
                'category_id' => $data['category_id'],
                'name' => $text($data['name']),
                // O texto de exemplo nunca fica publicado.
                'description' => array_diff_assoc($text($data['description'] ?? []), SampleMenu::DESCRIPTION) ?: null,
                'price_cents' => $cents($data['price']),
                'tag' => $data['tag'] ?? null,
                'allergens' => array_values(array_unique($data['allergens'] ?? [])),
                'sold_out' => (bool) ($data['sold_out'] ?? false),
                'is_visible' => (bool) ($data['is_visible'] ?? true),
                'is_sample' => false, // o dono já o fez seu
            ]);

            // Opções: atualiza as que existem, cria as novas e apaga as que saíram.
            $keepGroups = [];
            foreach (array_values($data['option_groups'] ?? []) as $gi => $g) {
                $groupData = ['name' => $text($g['name']), 'required' => (bool) ($g['required'] ?? true), 'position' => $gi];
                $group = $dish->optionGroups()->whereKey($g['id'] ?? 0)->first();
                $group ? $group->update($groupData) : $group = $dish->optionGroups()->create($groupData);
                $keepGroups[] = $group->id;
                $keepOptions = [];
                foreach (array_values($g['options']) as $oi => $o) {
                    $optionData = ['name' => $text($o['name']), 'extra_cents' => $cents($o['extra'] ?? null), 'position' => $oi];
                    $option = $group->options()->whereKey($o['id'] ?? 0)->first();
                    $option ? $option->update($optionData) : $option = $group->options()->create($optionData);
                    $keepOptions[] = $option->id;
                }
                $group->options()->whereNotIn('id', $keepOptions)->get()->each->delete();
            }
            $dish->optionGroups()->whereNotIn('id', $keepGroups)->get()->each->delete();
        });

        return back()->with('success', 'Guardado. O menu público atualiza em segundos.');
    }

    public function photo(Request $request, Dish $dish, DishPhoto $photos): RedirectResponse
    {
        $dish = $this->dishOf($this->restaurant(), $dish);
        $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:min_width=400,min_height=400'],
        ], [
            'photo.mimes' => 'Use uma foto em JPG, PNG ou WebP.',
            'photo.max' => 'A foto pode ter até 8 MB.',
            'photo.dimensions' => 'A foto precisa de ter pelo menos 400 × 400 px.',
        ]);

        try {
            $stored = $photos->store($request->file('photo'), $dish->restaurant_id);
        } catch (ImageRejected $e) {
            return back()->withErrors(['photo' => $e->getMessage()]);
        } catch (Throwable) {
            return back()->withErrors(['photo' => 'Não foi possível ler esta imagem. Tente outra foto.']);
        }

        $old = $dish->photo_path;
        $dish->update($stored);
        $photos->delete($old);

        return back()->with('success', 'Foto atualizada.');
    }

    public function deletePhoto(Dish $dish, DishPhoto $photos): RedirectResponse
    {
        $dish = $this->dishOf($this->restaurant(), $dish);
        $photos->delete($dish->photo_path);
        $dish->update(['photo_path' => null, 'photo_width' => null, 'photo_height' => null]);

        return back()->with('success', 'Foto removida.');
    }

    public function destroy(Dish $dish, DishPhoto $photos): RedirectResponse
    {
        $dish = $this->dishOf($this->restaurant(), $dish);
        $photos->delete($dish->photo_path);
        $dish->delete(); // os pedidos antigos guardam o nome e o preço; a ligação ao prato fica vazia

        return back()->with('success', 'Prato apagado.');
    }

    // ---------- Categorias

    private function categoryOf(Restaurant $restaurant, Category $category): Category
    {
        abort_unless($category->restaurant_id === $restaurant->id, 404);

        return $category;
    }

    private function categoryName(Request $request): array
    {
        $data = $request->validate([
            'name.pt' => ['required', 'string', 'max:40'],
            'name.en' => ['nullable', 'string', 'max:40'],
        ], ['name.pt.required' => 'Indique o nome da categoria.']);

        return array_filter(['pt' => trim($data['name']['pt']), 'en' => trim((string) ($data['name']['en'] ?? ''))]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $r = $this->restaurant();
        $name = $this->categoryName($request);
        $base = Str::slug($name['pt']) ?: 'categoria';
        $slug = $base;
        for ($i = 2; $r->categories()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }
        $r->categories()->create(['slug' => $slug, 'name' => $name, 'position' => (int) $r->categories()->max('position') + 1]);

        return back()->with('success', 'Categoria criada.');
    }

    public function updateCategory(Request $request, Category $category): RedirectResponse
    {
        $category = $this->categoryOf($this->restaurant(), $category);
        $category->update(['name' => $this->categoryName($request)]);

        return back()->with('success', 'Categoria guardada.');
    }

    public function reorderCategories(Request $request): RedirectResponse
    {
        $r = $this->restaurant();
        $ids = $request->validate([
            'ordem' => ['required', 'array'],
            'ordem.*' => ['integer', Rule::exists('categories', 'id')->where('restaurant_id', $r->id)],
        ])['ordem'];

        DB::transaction(function () use ($r, $ids) {
            foreach (array_values($ids) as $position => $id) {
                $r->categories()->whereKey($id)->update(['position' => $position]);
            }
            $r->bumpMenuVersion();
        });

        return back()->with('success', 'Ordem guardada.');
    }

    public function destroyCategory(Category $category): RedirectResponse
    {
        $category = $this->categoryOf($this->restaurant(), $category);
        if ($category->dishes()->exists()) {
            return back()->withErrors(['category' => 'Mova ou apague os pratos antes de apagar a categoria.']);
        }
        $category->delete();

        return back()->with('success', 'Categoria apagada.');
    }
}
