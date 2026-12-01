<?php

namespace App\Actions;

use App\Models\Payment;
use App\Models\TableSession;
use App\Payments\PaymentGateway;
use App\Support\Bill;
use App\Support\Nif;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Começa o pagamento de uma parte da conta da mesa. O valor é sempre calculado aqui,
 * a partir da conta; o browser só diz como quer dividir, a gorjeta e o NIF.
 */
class StartPayment
{
    public const METHODS = ['mbway', 'card', 'wallet'];

    public function __construct(private PaymentGateway $gateway) {}

    /**
     * @param  array{mode: string, parts?: int, units?: string[], tip_cents?: int, nif?: ?string, email?: ?string, method: string}  $input
     * @return array{payment: Payment, client_secret: string}
     */
    public function handle(TableSession $session, array $input): array
    {
        $restaurant = $session->restaurant;

        if (! $restaurant->acceptsOrders()) {
            throw ValidationException::withMessages(['method' => 'Os pagamentos pela QMenu estão desligados neste restaurante. Peça a conta ao empregado.']);
        }
        if ($session->closed_at) {
            throw ValidationException::withMessages(['session' => 'Esta conta já está fechada.']);
        }
        if (! $restaurant->stripe_charges_enabled && config('qmenu.payments') !== 'fake') {
            throw ValidationException::withMessages(['method' => 'Este restaurante ainda não aceita pagamentos pela QMenu. Peça a conta ao empregado.']);
        }
        if (! in_array($input['method'], array_intersect(self::METHODS, $restaurant->payment_methods), true)) {
            throw ValidationException::withMessages(['method' => 'Este método de pagamento não está disponível neste restaurante.']);
        }
        if (filled($input['nif'] ?? null) && ! Nif::valid($input['nif'])) {
            throw ValidationException::withMessages(['nif' => 'Este NIF não é válido. Confirme os 9 dígitos ou deixe em branco.']);
        }

        return DB::transaction(function () use ($session, $input, $restaurant) {
            // Bloqueia a conta: duas pessoas a pagar ao mesmo tempo não podem pagar a mesma parte.
            TableSession::whereKey($session->id)->lockForUpdate()->first();
            $bill = new Bill($session->fresh());
            $mode = $input['mode'];

            if ($mode === 'items' && ! $bill->itemsSplitAllowed()) {
                throw ValidationException::withMessages(['mode' => 'Já foi paga uma parte da conta sem escolher itens. Escolha Tudo ou Partes iguais.']);
            }
            if (($mode === 'equal' && ! $restaurant->split_equal) || ($mode === 'items' && ! $restaurant->split_items)) {
                throw ValidationException::withMessages(['mode' => 'Este restaurante não permite dividir a conta desta forma.']);
            }

            $units = $mode === 'items' ? array_values(array_unique($input['units'] ?? [])) : null;
            $amount = $bill->amountFor($mode, (int) ($input['parts'] ?? 2), $units ?? []);

            if ($mode === 'items' && $amount !== (int) $bill->units->whereIn('key', $units)->sum('price_cents')) {
                throw ValidationException::withMessages(['units' => 'Alguns destes itens já foram pagos ou estão a ser pagos por outra pessoa. A conta foi atualizada.']);
            }
            if ($amount <= 0) {
                throw ValidationException::withMessages(['mode' => $bill->reservedCents > 0
                    ? 'Outra pessoa está a pagar o que falta. Aguarde um momento.'
                    : 'A conta desta mesa já está paga.']);
            }
            if ($amount < 50) {
                throw ValidationException::withMessages(['mode' => 'O valor mínimo de um pagamento é 0,50 €.']);
            }

            $tip = max(0, min((int) ($input['tip_cents'] ?? 0), $amount)); // gorjeta até 100% da parte
            $payment = Payment::create([
                'restaurant_id' => $restaurant->id,
                'table_session_id' => $session->id,
                'split_mode' => $mode,
                'units' => $units,
                'amount_cents' => $amount,
                'tip_cents' => $tip,
                'method' => $input['method'],
                'nif' => filled($input['nif'] ?? null) ? $input['nif'] : null,
                'email' => filled($input['email'] ?? null) ? $input['email'] : null,
            ]);

            $intent = $this->gateway->createIntent($restaurant, $payment->setRelation('session', $session));
            $payment->update(['provider_intent_id' => $intent['id']]);

            return ['payment' => $payment, 'client_secret' => $intent['client_secret']];
        });
    }
}
