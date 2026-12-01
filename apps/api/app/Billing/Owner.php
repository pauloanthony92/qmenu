<?php

namespace App\Billing;

use App\Models\Restaurant;
use App\Models\User;

/** O dono do restaurante (quem recebe os emails da mensalidade). */
class Owner
{
    public static function of(Restaurant $r): ?User
    {
        return $r->users()->wherePivot('role', 'owner')->orderBy('users.id')->first();
    }
}
