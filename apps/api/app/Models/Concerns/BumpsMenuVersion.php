<?php

namespace App\Models\Concerns;

use App\Models\Restaurant;

/**
 * Qualquer alteração ao menu sobe a versão do menu do restaurante,
 * o que invalida a cache do site público (ver Restaurant::bumpMenuVersion).
 */
trait BumpsMenuVersion
{
    abstract public function menuRestaurant(): ?Restaurant;

    protected static function bootBumpsMenuVersion(): void
    {
        $bump = fn ($model) => $model->menuRestaurant()?->bumpMenuVersion();

        static::saved($bump);
        static::deleted($bump);
    }
}
