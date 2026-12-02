<?php

namespace App\Enums;

enum StaffRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Staff = 'staff';
    case Kitchen = 'kitchen';

    /** Quem pode avançar um pedido para este estado. */
    public function canMoveOrderTo(OrderStatus $to): bool
    {
        return match ($this) {
            self::Owner, self::Manager => true,
            // A cozinha prepara; a sala serve.
            self::Kitchen => in_array($to, [OrderStatus::Preparing, OrderStatus::Ready], true),
            self::Staff => in_array($to, [OrderStatus::Served, OrderStatus::Preparing, OrderStatus::Ready], true),
        };
    }

    /** Quem confirma ou recusa os pedidos no balcão (não a cozinha). */
    public function canConfirmOrders(): bool
    {
        return $this !== self::Kitchen;
    }

    public function canCancelOrders(): bool
    {
        return in_array($this, [self::Owner, self::Manager], true);
    }
}
