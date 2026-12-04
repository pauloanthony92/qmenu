<?php

namespace App\Events;

use App\Models\Reservation;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Reserva nova ou mudada (pedida, aceite, recusada, cancelada): o painel atualiza a lista. */
class ReservationChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public bool $afterCommit = true;

    public function __construct(public Reservation $reservation) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('restaurants.'.$this->reservation->restaurant_id.'.orders')];
    }

    public function broadcastAs(): string
    {
        return 'reservation.changed';
    }

    public function broadcastWith(): array
    {
        return ['type' => 'reservation', 'id' => $this->reservation->public_id, 'status' => $this->reservation->status, 'party_size' => $this->reservation->party_size];
    }
}
