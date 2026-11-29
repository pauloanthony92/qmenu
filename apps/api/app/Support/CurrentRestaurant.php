<?php

namespace App\Support;

use App\Enums\StaffRole;
use App\Models\Restaurant;
use App\Models\User;

/**
 * Restaurante em que a pessoa está a trabalhar no painel.
 * Guardado na sessão; por omissão, o primeiro restaurante da sua equipa.
 * Lê sempre o pedido atual (nunca o guarda), para funcionar com servidores de longa duração.
 */
class CurrentRestaurant
{
    /** @var array<int, Restaurant|null> cache por utilizador, dentro do mesmo pedido */
    private array $resolved = [];

    public function get(): ?Restaurant
    {
        $request = request();
        /** @var User|null $user */
        $user = $request->user();
        if (! $user) {
            return null;
        }

        $id = $request->hasSession() ? $request->session()->get('restaurant_id') : null;
        $key = $user->id.':'.$id;
        if (array_key_exists($key, $this->resolved)) {
            return $this->resolved[$key];
        }

        $restaurant = ($id ? $user->restaurants()->whereKey($id)->first() : null)
            ?? $user->restaurants()->orderBy('restaurants.id')->first();

        if ($restaurant && $request->hasSession()) {
            $request->session()->put('restaurant_id', $restaurant->id);
        }

        return $this->resolved[$key] = $restaurant;
    }

    public function role(): ?StaffRole
    {
        $role = $this->get()?->pivot?->role;

        return $role ? StaffRole::from($role) : null;
    }

    public function switchTo(Restaurant $restaurant): void
    {
        request()->session()->put('restaurant_id', $restaurant->id);
        $this->resolved = [];
    }
}
