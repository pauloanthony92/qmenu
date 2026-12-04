<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Estado do pedido mudou. Vai para o telemóvel do cliente por um canal público
 * cujo nome é o ULID do pedido (impossível de adivinhar) e para o painel do restaurante.
 */
class OrderStatusChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public bool $afterCommit = true;

    public function __construct(public Order $order) {}

    public function broadcastOn(): array
    {
        return [
            new Channel('orders.'.$this->order->public_id),
            new PrivateChannel('restaurants.'.$this->order->restaurant_id.'.orders'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'order.status';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->order->public_id,
            'status' => $this->order->status->value,
            'status_changed_at' => $this->order->status_changed_at?->toIso8601String(),
            // Para os avisos por voz do painel ("Mesa 7: 2 Bacalhau à Brás").
            'table' => $this->order->table?->label,
            'kind' => $this->order->kind,
            'pickup_name' => $this->order->isTakeaway() ? $this->order->customer_name : null,
            'items' => $this->order->items->map(fn ($i) => ['name' => is_array($i->name) ? ($i->name['pt'] ?? reset($i->name)) : $i->name, 'quantity' => $i->quantity])->values()->all(),
        ];
    }
}
