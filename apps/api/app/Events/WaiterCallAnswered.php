<?php

namespace App\Events;

use App\Models\WaiterCall;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Uma chamada foi atendida: as outras Salas abertas atualizam. */
class WaiterCallAnswered implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public bool $afterCommit = true;

    public function __construct(public WaiterCall $call) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('restaurants.'.$this->call->restaurant_id.'.orders')];
    }

    public function broadcastAs(): string
    {
        return 'waiter.answered';
    }

    public function broadcastWith(): array
    {
        return ['call' => ['id' => $this->call->id]];
    }
}
