<?php

namespace App\Jobs;

use App\Events\PaymentUpdated;
use App\Invoicing\InvoicingManager;
use App\Models\Payment;
use App\Support\Bill;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Pede ao software de faturação do restaurante a fatura-recibo de um pagamento.
 * Se o software falhar, tenta de novo ao longo de cerca de uma hora; depois fica
 * em "Faturas por emitir" no painel, onde se pode tentar outra vez.
 */
class IssueInvoice implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 6;

    public function __construct(public int $paymentId) {}

    public function uniqueId(): string
    {
        return (string) $this->paymentId;
    }

    public function backoff(): array
    {
        return [30, 120, 300, 900, 1800];
    }

    public function handle(InvoicingManager $invoicing): void
    {
        $payment = Payment::with('restaurant', 'session.table', 'order.items')->find($this->paymentId);
        if (! $payment || $payment->status !== 'succeeded' || $payment->invoice_status === 'issued') {
            return;
        }

        $payment->increment('invoice_attempts');
        $restaurant = $payment->restaurant;

        $result = $invoicing->for($restaurant)->issueInvoiceReceipt($restaurant, [
            'date' => $payment->paid_at->setTimezone($restaurant->timezone)->format('d/m/Y'),
            'nif' => $payment->nif,
            'email' => $payment->email,
            'reference' => 'QMenu '.$payment->public_id,
            'lines' => $payment->order
                ? Bill::orderLines($payment->order)
                : (new Bill($payment->session))->invoiceLines($payment, 'Consumo mesa '.$payment->session->table->label),
        ]);

        $payment->update([
            'invoice_status' => 'issued',
            'invoice_number' => $result['number'],
            'invoice_atcud' => $result['atcud'],
            'invoice_url' => $result['url'],
            'invoice_error' => null,
        ]);
        PaymentUpdated::dispatch($payment);
    }

    public function failed(Throwable $e): void
    {
        Payment::whereKey($this->paymentId)->update([
            'invoice_status' => 'failed',
            'invoice_error' => mb_substr($e->getMessage(), 0, 250),
        ]);
    }
}
