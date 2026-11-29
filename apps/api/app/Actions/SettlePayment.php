<?php

namespace App\Actions;

use App\Events\PaymentUpdated;
use App\Events\TableClosed;
use App\Jobs\IssueInvoice;
use App\Models\Payment;
use App\Models\TableSession;
use App\Support\Bill;
use Illuminate\Support\Facades\DB;

/** Resultado do pagamento vindo do fornecedor (webhook): confirma ou recusa. */
class SettlePayment
{
    public function succeeded(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if ($payment->status === 'succeeded') {
                return; // o fornecedor pode repetir o mesmo aviso
            }

            $payment->update(['status' => 'succeeded', 'paid_at' => now(), 'invoice_status' => 'pending', 'failure_reason' => null]);

            $session = TableSession::whereKey($payment->table_session_id)->lockForUpdate()->first();
            if ($session->closed_at === null && (new Bill($session))->remainingCents() === 0) {
                $session->update(['closed_at' => now()]);
                TableClosed::dispatch($session);
            }

            IssueInvoice::dispatch($payment->id)->afterCommit();
            PaymentUpdated::dispatch($payment);
        });
    }

    public function failed(Payment $payment, string $reason): void
    {
        if ($payment->status !== 'pending') {
            return;
        }
        $payment->update(['status' => 'failed', 'failure_reason' => mb_substr($reason, 0, 250)]);
        PaymentUpdated::dispatch($payment);
    }
}
