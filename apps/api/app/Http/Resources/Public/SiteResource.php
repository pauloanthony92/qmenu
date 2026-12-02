<?php

namespace App\Http\Resources\Public;

use App\Models\Category;
use App\Models\Dish;
use App\Models\Restaurant;
use App\Support\OpeningStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Site público de um restaurante. Segue o contrato em docs/api/public-v1.yaml.
 *
 * @property Restaurant $resource
 */
class SiteResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $r = $this->resource;
        $hours = app(OpeningStatus::class)->for($r);
        $preview = (bool) $request->attributes->get('qmenu_preview', false);

        return [
            'preview' => $preview,
            'restaurant' => [
                'id' => $r->id,
                'slug' => $r->slug,
                'name' => $r->name,
                'template' => $r->template->value,
                'service' => $r->service_mode->value,
                'brand' => ['primary' => $r->brand_primary, 'accent' => $r->brand_accent],
                'cover' => $this->image($r->cover_path, $r->cover_width, $r->cover_height),
                'logo' => $this->image($r->logo_path, $r->logo_width, $r->logo_height),
                'tagline' => $this->text($r->tagline, $r->locales),
                'address' => $r->address,
                'phone' => $r->phone,
                'email' => $r->email,
                'social' => ['instagram' => $r->instagram, 'facebook' => $r->facebook, 'tiktok' => $r->tiktok],
                'google_review_url' => $r->google_maps_url,
                'whatsapp_optin' => (bool) $r->whatsapp_optin,
                'locales' => $r->locales,
                'default_locale' => $r->default_locale,
                'timezone' => $r->timezone,
            ],
            'hours' => $hours,
            'ordering' => [
                'enabled' => ! $preview && $r->ordering_enabled && $r->acceptsOrders() && $hours['is_open'],
                // Pedidos desligados pelo restaurante ou pela mensalidade (não é "fora de horas").
                'paused' => ! $preview && (! $r->ordering_enabled || ! $r->acceptsOrders()),
                'payment_methods' => array_values($r->payment_methods),
                'tip_percentages' => array_values($r->tip_percentages),
                'split' => ['equal' => $r->split_equal, 'items' => $r->split_items],
            ],
            // Encomendas para levantar e reservas de mesa (ligadas pelo restaurante).
            'takeaway' => [
                'enabled' => ! $preview && $r->takeaway_enabled && $r->acceptsOrders(),
                'pay_online' => $r->takeawayPaysOnline(),
                'lead_minutes' => (int) $r->takeaway_lead_minutes,
            ],
            'reservations' => [
                'enabled' => ! $preview && $r->reservations_enabled && $r->acceptsOrders(),
                'max_party' => (int) $r->reservation_max_party,
                'days_ahead' => \App\Support\Slots::RESERVATION_DAYS_AHEAD,
            ],
            'menu' => [
                'version' => $r->menu_version,
                'categories' => $r->categories
                    ->where('is_visible', true)
                    ->map(fn (Category $c) => [
                        'id' => $c->id,
                        'slug' => $c->slug,
                        'name' => $this->text($c->name, $r->locales),
                        'dishes' => $c->dishes
                            ->where('is_visible', true)
                            ->map(fn (Dish $d) => $this->dish($d, $r->locales))
                            ->values()->all(),
                    ])
                    ->filter(fn ($c) => count($c['dishes']) > 0)
                    ->values()->all(),
            ],
            'canonical_url' => $r->siteUrl(),
        ];
    }

    private function dish(Dish $d, array $locales): array
    {
        return [
            'id' => $d->id,
            'name' => $this->text($d->name, $locales),
            'description' => $this->text($d->description, $locales),
            'price_cents' => $d->price_cents,
            'photo' => $this->image($d->photo_path, $d->photo_width, $d->photo_height),
            'tag' => $d->tag?->value,
            'allergens' => array_values($d->allergens ?? []),
            'sold_out' => $d->sold_out,
            'option_groups' => $d->optionGroups->map(fn ($g) => [
                'id' => $g->id,
                'name' => $this->text($g->name, $locales),
                'required' => $g->required,
                'options' => $g->options->map(fn ($o) => [
                    'id' => $o->id,
                    'name' => $this->text($o->name, $locales),
                    'extra_cents' => $o->extra_cents,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /** Só os idiomas ativos e não vazios; o português existe sempre. */
    private function text(?array $value, array $locales): ?array
    {
        if (! $value || blank($value['pt'] ?? null)) {
            return null;
        }

        return collect($value)
            ->only($locales)
            ->filter(fn ($v) => filled($v))
            ->all();
    }

    private function image(?string $path, ?int $w, ?int $h): ?array
    {
        if (! $path) {
            return null;
        }

        return ['url' => Storage::disk('public')->url($path), 'width' => $w ?? 0, 'height' => $h ?? 0];
    }
}
