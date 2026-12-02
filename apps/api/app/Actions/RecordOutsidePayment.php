<?php

namespace App\Actions;

use App\Events\PaymentUpdated;
use App\Events\TableClosed;
use App\Models\Payment;
use App\Models\TableSession;
use App\Models\User;
use App\Support\Bill;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pagamento feito fora da app (dinheiro, terminal, MB WAY direto), registado pela Sala.
 * Conta para a conta da mesa; a fatura sai do programa do restaurante (a QMenu não fatura).
 */
class RecordOutsidePayment
{
    public const METHODS = ['cash' => 'Dinheiro', 'terminal' => 'Multibanco / terminal', 'mbway_direct' => 'MB WAY direto', 'other' => 'Outro'];

    /** @return array{0: Payment, 1: bool} o pagamento e se a conta ficou paga */
    public function handle(TableSession $session, User $by, string $method, ?int $amountCents = null): array
    {
        return DB::transaction(function () use ($session, $by, $method, $amountCents) {
            $session = TableSession::whereKey($session->id)->lockForUpdate()->first();
            $remaining = (new Bill($session))->remainingCents();
            $amount = $amountCents ?? $remaining;

            if ($remaining === 0) {
                throw ValidationException::withMessages(['amount_cents' => 'Esta conta já está paga.']);
            }
            if ($amount < 1 || $amount > $remaining) {
                throw ValidationException::withMessages(['amount_cents' => 'O valor é maior do que o que falta pagar ('.number_format($remaining / 100, 2, ',', ' ').' €).']);
            }

            $payment = Payment::create([
                'restaurant_id' => $session->restaurant_id,
                'table_session_id' => $session->id,
                'split_mode' => 'outside',
                'amount_cents' => $amount,
                'tip_cents' => 0,
                'method' => $method,
                'status' => 'succeeded',
                'paid_at' => now(),
                'invoice_status' => 'not_requested',
                'recorded_by' => $by->id,
            ]);

            $settled = (new Bill($session->fresh()))->remainingCents() === 0;
            if ($settled) {
                $session->update(['closed_at' => now()]);
                TableClosed::dispatch($session);
            }
            PaymentUpdated::dispatch($payment);

            return [$payment, $settled];
        });
    }
}
