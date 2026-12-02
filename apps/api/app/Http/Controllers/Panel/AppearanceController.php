<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Template;
use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Support\CurrentRestaurant;
use App\Support\ImageRejected;
use App\Support\ImageUpload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Aparência do site público: template, cores, logótipo, capa e frase de apresentação. */
class AppearanceController extends Controller
{
    public function __construct(private CurrentRestaurant $current) {}

    private function restaurant(): Restaurant
    {
        $restaurant = $this->current->get();
        abort_unless(in_array($this->current->role()?->value, ['owner', 'manager'], true), 403, 'Só o dono ou o gerente mudam a aparência.');

        return $restaurant;
    }

    public function edit(): Response
    {
        $r = $this->restaurant();
        $url = fn (?string $path) => $path ? Storage::disk('public')->url($path) : null;

        return Inertia::render('restaurant/Appearance', [
            'locales' => $r->locales,
            'appearance' => [
                'template' => $r->template->value,
                'brand_primary' => $r->brand_primary,
                'brand_accent' => $r->brand_accent,
                'tagline' => (object) ($r->tagline ?? []),
                'logo_url' => $url($r->logo_path),
                'cover_url' => $url($r->cover_path),
                'site_url' => $r->siteUrl(),
                'preview_url' => $r->previewUrl(),
                'published' => (bool) $r->is_active,
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $r = $this->restaurant();
        $data = $request->validate([
            'template' => ['required', Rule::enum(Template::class)],
            'brand_primary' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'brand_accent' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'tagline.pt' => ['nullable', 'string', 'max:80'],
            'tagline.en' => ['nullable', 'string', 'max:80'],
        ], [
            'template.*' => 'Escolha um dos templates.',
            'brand_primary.regex' => 'Use uma cor no formato #173F35.',
            'brand_accent.regex' => 'Use uma cor no formato #D97736.',
        ]);

        $r->update([
            'template' => $data['template'],
            'brand_primary' => strtoupper($data['brand_primary']),
            'brand_accent' => strtoupper($data['brand_accent']),
            'tagline' => array_filter(['pt' => trim((string) ($data['tagline']['pt'] ?? '')), 'en' => trim((string) ($data['tagline']['en'] ?? ''))]) ?: null,
            'appearance_saved_at' => now(),
        ]);
        $r->bumpMenuVersion();

        return back()->with('success', 'Aparência guardada.');
    }

    public function logo(Request $request, ImageUpload $images): RedirectResponse
    {
        return $this->image($request, $images, 'logo', 'Logótipo atualizado.');
    }

    public function cover(Request $request, ImageUpload $images): RedirectResponse
    {
        return $this->image($request, $images, 'cover', 'Capa atualizada.');
    }

    private function image(Request $request, ImageUpload $images, string $kind, string $done): RedirectResponse
    {
        $r = $this->restaurant();
        $request->validate(['image' => ImageUpload::rules()], ['image.*' => ImageUpload::sizeMessage()]);

        try {
            $img = $images->store($request->file('image'), $r->id, $kind);
        } catch (ImageRejected $e) {
            return back()->withErrors(['image' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e); // nos registos fica a causa real (ex.: pasta das fotos sem permissão de escrita)

            return back()->withErrors(['image' => 'Não foi possível guardar esta imagem. Experimente outra ou tente mais tarde.']);
        }

        $old = $r->{"{$kind}_path"};
        $r->update(["{$kind}_path" => $img['path'], "{$kind}_width" => $img['width'], "{$kind}_height" => $img['height']]);
        $images->delete($old);
        $r->bumpMenuVersion();

        return back()->with('success', $done);
    }
}
