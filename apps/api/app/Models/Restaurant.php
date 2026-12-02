<?php

namespace App\Models;

use App\Enums\ServiceMode;
use App\Enums\Template;
use App\Jobs\PurgeSiteCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Restaurant extends Model
{
    protected $guarded = ['id', 'menu_version'];

    protected $hidden = ['invoicing_api_key'];

    protected function casts(): array
    {
        return [
            'template' => Template::class,
            'service_mode' => ServiceMode::class,
            'tagline' => 'array',
            'locales' => 'array',
            'payment_methods' => 'array',
            'tip_percentages' => 'array',
            'ordering_enabled' => 'boolean',
            'split_equal' => 'boolean',
            'split_items' => 'boolean',
            'is_active' => 'boolean',
            'trial_ends_at' => 'datetime',
            'appearance_saved_at' => 'datetime',
            'qr_printed_at' => 'datetime',
            'pay_at_waiter_chosen_at' => 'datetime',
            'published_at' => 'datetime',
            'billing_exempt' => 'boolean',
            'whatsapp_optin' => 'boolean',
            'confirm_orders' => 'boolean',
            'takeaway_enabled' => 'boolean',
            'reservations_enabled' => 'boolean',
            'paid_until' => 'datetime',
            'past_due_since' => 'datetime',
            'suspended_at' => 'datetime',
            'offline_at' => 'datetime',
            'billing_notices' => 'array',
            'admin_suspended_at' => 'datetime',
            'admin_offline_at' => 'datetime',
            'stripe_charges_enabled' => 'boolean',
            'invoicing_api_key' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        // Mudanças nos dados públicos do restaurante também invalidam o site.
        static::updated(function (Restaurant $restaurant) {
            $changed = collect($restaurant->getChanges())->keys()->diff(['menu_version', 'updated_at']);
            if ($changed->isNotEmpty()) {
                $restaurant->bumpMenuVersion();
            }
        });
    }

    public function users(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    public function subscriptionInvoices(): HasMany
    {
        return $this->hasMany(SubscriptionInvoice::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    public function openingHours(): HasMany
    {
        return $this->hasMany(OpeningHour::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class)->orderBy('position');
    }

    public function dishes(): HasMany
    {
        return $this->hasMany(Dish::class);
    }

    public function tables(): HasMany
    {
        return $this->hasMany(Table::class)->orderByRaw('LENGTH(label), label');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /** Encomendas com pagamento online só com o Stripe ligado (ou pagamentos simulados). */
    public function takeawayPaysOnline(): bool
    {
        return $this->takeaway_payment === 'online' && ($this->stripe_charges_enabled || config('qmenu.payments') === 'fake');
    }

    public function whatsappContacts(): HasMany
    {
        return $this->hasMany(WhatsappContact::class);
    }

    /** Sobe a versão sem disparar eventos e pede ao Astro para esquecer a cache deste restaurante. */
    public function bumpMenuVersion(): void
    {
        static::whereKey($this->getKey())->increment('menu_version');
        $this->menu_version = (int) static::whereKey($this->getKey())->value('menu_version');
        $this->syncOriginalAttribute('menu_version');

        PurgeSiteCache::dispatch($this->getKey())->afterCommit();
    }

    /** Todos os domínios que servem este restaurante (subdomínio QMenu e domínios próprios). */
    public function hosts(): array
    {
        return collect([$this->slug.'.'.config('qmenu.root_domain')])
            ->merge($this->domains()->pluck('host'))
            ->unique()
            ->values()
            ->all();
    }

    /** URL canónica: o domínio próprio principal, se existir. */
    /** Aceita pedidos e pagamentos pela QMenu? Não, se a mensalidade está suspensa. */
    public function acceptsOrders(): bool
    {
        if ($this->admin_suspended_at !== null || $this->admin_offline_at !== null) {
            return false; // ação da QMenu: só o admin a levanta
        }

        return ! in_array(\App\Billing\BillingStatus::for($this), [\App\Enums\BillingState::Suspended, \App\Enums\BillingState::Offline], true);
    }

    /** O site saiu do ar (mensalidade por pagar há 30 dias, ou pela QMenu)? */
    public function isOffline(): bool
    {
        return $this->offline_at !== null || $this->admin_offline_at !== null;
    }

    /** O painel fica limitado à Mensalidade (e aos pedidos ao vivo)? Não quando só o site está fora do ar pela QMenu. */
    public function panelRestricted(): bool
    {
        if ($this->admin_suspended_at !== null) {
            return true;
        }

        return in_array(\App\Billing\BillingStatus::for($this), [\App\Enums\BillingState::Suspended, \App\Enums\BillingState::Offline], true);
    }

    /** Endereço do site com o token de pré-visualização (funciona antes de publicar). */
    public function previewUrl(): string
    {
        return rtrim($this->siteUrl(), '/').'/?preview='.\App\Support\PreviewToken::for($this);
    }

    public function siteUrl(): string
    {
        $primary = $this->domains()->where('is_primary', true)->value('host');

        if ($primary) {
            return 'https://'.$primary;
        }

        return str_replace('{slug}', $this->slug, config('qmenu.site_url_template'));
    }
}
