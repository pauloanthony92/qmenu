<?php

namespace App\Events;

use App\Models\Payment;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Pagamento confirmado, falhado ou fatura emitida. Vai para todos os telemóveis da mesa
 * (canal público com o ULID da conta) e para a sala do restaurante.
 */
class PaymentUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public bool $afterCommit = true;

    public function __construct(public Payment $payment) {}

    public function broadcastOn(): array
    {
        $session = $this->payment->session;

        return array_values(array_filter([
            // Encomendas pagas online não têm conta de mesa: o cliente acompanha pelo pedido.
            $session ? new Channel('table-sessions.'.$session->public_id) : null,
            new PrivateChannel('restaurants.'.$this->payment->restaurant_id.'.orders'),
        ]));
    }

    public function broadcastAs(): string
    {
        return 'payment.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->payment->public_id,
            'status' => $this->payment->status,
            'invoice_status' => $this->payment->invoice_status,
            'table' => $this->payment->session?->table?->label, // para o aviso por voz
        ];
    }
}
