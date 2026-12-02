<?php

namespace App\Actions;

use App\Events\PaymentUpdated;
use App\Models\Payment;
use App\Models\TableSession;
use App\Support\Bill;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * O cliente avisa pela app que vai pagar ao empregado (dinheiro ou terminal).
 * A parte fica reservada até a Sala confirmar ("recebido") ou recusar ("não recebido").
 */
class RequestOutsidePayment
{
    public const METHODS = ['cash', 'terminal'];

    public function handle(TableSession $session, array $input): Payment
    {
        $restaurant = $session->restaurant;
        if (! in_array('waiter', $restaurant->payment_methods ?? [], true)) {
            throw ValidationException::withMessages(['method' => 'Este restaurante não aceita pagar ao empregado pela app. Chame o empregado.']);
        }
        if (! in_array($input['method'] ?? null, self::METHODS, true)) {
            throw ValidationException::withMessages(['method' => 'Escolha dinheiro ou terminal.']);
        }
        if ($session->closed_at) {
            throw ValidationException::withMessages(['session' => 'Esta conta já está fechada.']);
        }

        $payment = DB::transaction(function () use ($session, $input, $restaurant) {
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

            return Payment::create([
                'restaurant_id' => $restaurant->id,
                'table_session_id' => $session->id,
                'split_mode' => $mode,
                'units' => $units,
                'amount_cents' => $amount,
                'tip_cents' => 0,
                'method' => $input['method'],
                'status' => 'awaiting_staff',
                'invoice_status' => 'not_requested',
            ]);
        });

        PaymentUpdated::dispatch($payment);

        return $payment;
    }
}
