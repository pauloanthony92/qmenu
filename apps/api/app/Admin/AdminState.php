<?php

namespace App\Admin;

use App\Billing\BillingStatus;
use App\Models\Restaurant;

/** Estado de um restaurante visto pelo admin: ações da QMenu primeiro, depois a mensalidade. Cada restaurante tem um só. */
class AdminState
{
    public const LABELS = [
        'exempt' => 'Isento',
        'admin_offline' => 'Fora do ar pela QMenu',
        'admin_suspended' => 'Suspenso pela QMenu',
        'offline' => 'Fora do ar',
        'suspended' => 'Suspenso',
        'past_due' => 'Pagamento em falta',
        'active' => 'Ativo',
        'trial' => 'Grátis',
    ];

    public static function for(Restaurant $r): string
    {
        return match (true) {
            (bool) $r->billing_exempt => 'exempt',
            $r->admin_offline_at !== null => 'admin_offline',
            $r->admin_suspended_at !== null => 'admin_suspended',
            default => BillingStatus::for($r)->value,
        };
    }
}
