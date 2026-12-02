<?php

namespace App\Actions;

use App\Events\PaymentUpdated;
use App\Events\TableClosed;
use App\Models\Payment;
use App\Models\TableSession;
use App\Models\User;
use App\Support\Bill;
use Illuminate\Support\Facades\DB;

/** A Sala responde ao "vou pagar ao empregado": recebido (fica pago) ou não recebido (cancela). */
class ConfirmOutsidePayment
{
    /** @return bool se a conta da mesa ficou paga */
    public function received(Payment $payment, User $by): bool
    {
        return DB::transaction(function () use ($payment, $by) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if ($payment->status !== 'awaiting_staff') {
                return false;
            }
            $payment->update(['status' => 'succeeded', 'paid_at' => now(), 'recorded_by' => $by->id, 'failure_reason' => null]);

            $session = TableSession::whereKey($payment->table_session_id)->lockForUpdate()->first();
            $settled = $session->closed_at === null && (new Bill($session))->remainingCents() === 0;
            if ($settled) {
                $session->update(['closed_at' => now()]);
                TableClosed::dispatch($session);
            }
            PaymentUpdated::dispatch($payment);

            return $settled;
        });
    }

    public function notReceived(Payment $payment, User $by): void
    {
        $changed = Payment::whereKey($payment->id)->where('status', 'awaiting_staff')->update([
            'status' => 'cancelled',
            'failure_reason' => 'O empregado não confirmou o pagamento. Fale com ele à mesa.',
            'recorded_by' => $by->id,
            'updated_at' => now(),
        ]);
        if ($changed) {
            PaymentUpdated::dispatch($payment->fresh());
        }
    }
}
