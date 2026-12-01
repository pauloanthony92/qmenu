<?php

namespace App\Jobs;

use App\Billing\Owner;
use App\Invoicing\FakeInvoicingProvider;
use App\Invoicing\InvoiceXpressProvider;
use App\Mail\BillingAlert;
use App\Mail\SubscriptionInvoiceIssued;
use App\Models\SubscriptionInvoice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emite a fatura-recibo da mensalidade no InvoiceXpress da QMenu e envia-a ao dono.
 * Se falhar todas as tentativas, avisa a QMenu (QMENU_BILLING_ALERT_EMAIL) para emitir à mão.
 */
class IssueSubscriptionInvoice implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 6;

    public function __construct(public int $invoiceId) {}

    public function uniqueId(): string
    {
        return (string) $this->invoiceId;
    }

    public function backoff(): array
    {
        return [30, 120, 300, 900, 1800];
    }

    public function handle(): void
    {
        $invoice = SubscriptionInvoice::with('restaurant')->find($this->invoiceId);
        if (! $invoice || $invoice->status === 'issued') {
            return;
        }
        $invoice->increment('attempts');
        $r = $invoice->restaurant;
        $owner = Owner::of($r);
        $month = $invoice->period_start->locale('pt_PT')->translatedFormat('F Y');

        $document = [
            'date' => now('Europe/Lisbon')->format('d/m/Y'),
            'nif' => $r->nif,
            'email' => $owner?->email,
            'reference' => 'QMenu '.$invoice->stripe_invoice_id,
            'client' => [
                'name' => $r->legal_name ?: $r->name,
                'fiscal_id' => $r->nif,
                'address' => $r->billing_address,
                'postal_code' => $r->billing_postcode,
                'city' => $r->billing_city,
                'country' => 'Portugal',
                'email' => $owner?->email,
                'code' => 'restaurante-'.$r->id,
            ],
            'lines' => [[
                'name' => 'QMenu — mensalidade de '.$month,
                'quantity' => 1,
                'gross_cents' => $invoice->net_cents + $invoice->vat_cents,
                'vat_rate' => $invoice->vat_rate,
            ]],
        ];

        $result = config('qmenu.invoicing') === 'fake'
            ? app(FakeInvoicingProvider::class)->issueInvoiceReceipt($r, $document)
            : app(InvoiceXpressProvider::class)->issue(
                (string) config('qmenu.billing.invoicexpress_account'),
                (string) config('qmenu.billing.invoicexpress_key'),
                $document,
                fn (string $id) => $invoice->update(['provider_document_id' => $id]),
                $invoice->provider_document_id,
            );

        $invoice->update(['status' => 'issued', 'number' => $result['number'], 'atcud' => $result['atcud'], 'url' => $result['url'], 'error' => null]);

        if ($owner) {
            Mail::to($owner)->send(new SubscriptionInvoiceIssued($invoice->fresh('restaurant')));
        }
    }

    public function failed(Throwable $e): void
    {
        $invoice = SubscriptionInvoice::with('restaurant')->find($this->invoiceId);
        if (! $invoice) {
            return;
        }
        $invoice->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250)]);

        report($e);
        if ($to = config('qmenu.billing.alert_email')) {
            Mail::to($to)->send(new BillingAlert($invoice, $e->getMessage()));
        }
    }
}
