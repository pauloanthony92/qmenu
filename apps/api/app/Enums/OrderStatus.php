<?php

namespace App\Enums;

enum OrderStatus: string
{
    /** Encomenda com pagamento online ainda por pagar: a cozinha só a vê depois de paga. */
    case AwaitingPayment = 'awaiting_payment';
    /** À espera de o balcão confirmar (só com a opção "confirmar no balcão"). */
    case Pending = 'pending';
    case Received = 'received';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Served = 'served';
    case Cancelled = 'cancelled';

    /** Estados para onde a cozinha e a sala podem avançar a partir deste. */
    public function next(): array
    {
        return match ($this) {
            self::AwaitingPayment => [self::Pending, self::Received, self::Cancelled],
            self::Pending => [self::Received, self::Cancelled],
            self::Received => [self::Preparing, self::Cancelled],
            self::Preparing => [self::Ready, self::Cancelled],
            self::Ready => [self::Served],
            self::Served, self::Cancelled => [],
        };
    }

    /** Conta para o total da mesa e para a conta (por confirmar e cancelado não contam). */
    public function counts(): bool
    {
        return ! in_array($this, [self::AwaitingPayment, self::Pending, self::Cancelled], true);
    }

    public function canMoveTo(self $to): bool
    {
        return in_array($to, $this->next(), true);
    }
}
