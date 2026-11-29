<?php

namespace App\Events;

use App\Models\TableSession;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Conta da mesa fechada: a mesa volta a ficar livre em todos os ecrãs da sala. */
class TableClosed implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public bool $afterCommit = true;

    public function __construct(public TableSession $session) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('restaurants.'.$this->session->restaurant_id.'.orders')];
    }

    public function broadcastAs(): string
    {
        return 'table.closed';
    }

    public function broadcastWith(): array
    {
        return ['session_id' => $this->session->public_id];
    }
}
