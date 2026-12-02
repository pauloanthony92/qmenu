<?php

namespace App\Actions;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Payments\PaymentGateway;
use App\Support\Nif;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Pagamento online de uma encomenda: paga-se tudo de uma vez, sem gorjeta. */
class StartOrderPayment
{
    public function __construct(private PaymentGateway $gateway) {}

    /** @return array{payment: Payment, client_secret: string} */
    public function handle(Order $order, array $input): array
    {
        $restaurant = $order->restaurant;

        if (! $order->isTakeaway() || ! $order->pay_online) {
            throw ValidationException::withMessages(['order' => 'Esta encomenda paga-se ao levantar.']);
        }
        if ($order->status !== OrderStatus::AwaitingPayment) {
            throw ValidationException::withMessages(['order' => $order->status === OrderStatus::Cancelled ? 'Esta encomenda foi cancelada.' : 'Esta encomenda já está paga.']);
        }
        if (! $restaurant->stripe_charges_enabled && config('qmenu.payments') !== 'fake') {
            throw ValidationException::withMessages(['method' => 'Este restaurante deixou de aceitar pagamentos online. Ligue para o restaurante.']);
        }
        if (! in_array($input['method'], array_intersect(StartPayment::METHODS, $restaurant->payment_methods), true)) {
            throw ValidationException::withMessages(['method' => 'Este método de pagamento não está disponível neste restaurante.']);
        }
        if (filled($input['nif'] ?? null) && ! Nif::valid($input['nif'])) {
            throw ValidationException::withMessages(['nif' => 'Este NIF não é válido. Confirme os 9 dígitos ou deixe em branco.']);
        }

        return DB::transaction(function () use ($order, $input, $restaurant) {
            Order::whereKey($order->id)->lockForUpdate()->first();
            if ($order->payments()->where('status', 'succeeded')->exists()) {
                throw ValidationException::withMessages(['order' => 'Esta encomenda já está paga.']);
            }

            $payment = Payment::create([
                'restaurant_id' => $restaurant->id,
                'order_id' => $order->id,
                'split_mode' => 'all',
                'amount_cents' => $order->total_cents,
                'tip_cents' => 0,
                'method' => $input['method'],
                'nif' => filled($input['nif'] ?? null) ? $input['nif'] : null,
                'email' => filled($input['email'] ?? null) ? $input['email'] : null,
            ]);

            $intent = $this->gateway->createIntent($restaurant, $payment->setRelation('order', $order));
            $payment->update(['provider_intent_id' => $intent['id']]);

            return ['payment' => $payment, 'client_secret' => $intent['client_secret']];
        });
    }
}
