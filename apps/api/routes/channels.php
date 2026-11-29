<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

// Pedidos ao vivo de um restaurante (sala e cozinha).
// Fica fechado até existir a ligação utilizador ↔ restaurante (equipa e permissões, no painel).
Broadcast::channel('restaurants.{restaurantId}.orders', function ($user, int $restaurantId) {
    return false;
});

// O canal "orders.{ulid}" do telemóvel do cliente é público: o ULID do pedido não se adivinha
// e o canal só transporta o estado (recebido, em preparação, pronto, servido).
