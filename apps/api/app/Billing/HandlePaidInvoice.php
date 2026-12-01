<?php

namespace App\Billing;

use App\Jobs\IssueSubscriptionInvoice;
use App\Jobs\PurgeSiteCache;
use App\Mail\RestaurantReactivated;
use App\Models\Restaurant;
use App\Models\SubscriptionInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Mensalidade paga: ativa (ou reativa) o restaurante e emite a fatura da QMenu. Idempotente. */
class HandlePaidInvoice
{
    public function handle(Restaurant $r, string $stripeInvoiceId, CarbonImmutable $periodStart, CarbonImmutable $periodEnd): void
    {
        if (SubscriptionInvoice::where('stripe_invoice_id', $stripeInvoiceId)->exists()) {
            return; // aviso repetido
        }

        $wasBlocked = $r->suspended_at !== null || $r->offline_at !== null;
        $price = BillingStatus::price($r);

        try {
            $invoice = DB::transaction(function () use ($r, $stripeInvoiceId, $periodStart, $periodEnd, $price) {
                $invoice = SubscriptionInvoice::create([
                    'restaurant_id' => $r->id,
                    'stripe_invoice_id' => $stripeInvoiceId,
                    'period_start' => $periodStart,
                    'net_cents' => $price['net'],
                    'vat_rate' => BillingStatus::vatRate($r),
                    'vat_cents' => $price['vat'],
                ]);
                $r->update([
                    'subscription_status' => 'active',
                    'paid_until' => $periodEnd,
                    'past_due_since' => null,
                    'suspended_at' => null,
                    'offline_at' => null,
                    'billing_notices' => null, // novo ciclo: os avisos podem voltar a sair
                ]);

                return $invoice;
            });
        } catch (UniqueConstraintViolationException) {
            return; // dois avisos iguais ao mesmo tempo
        }

        IssueSubscriptionInvoice::dispatch($invoice->id)->afterCommit();

        if ($wasBlocked) {
            PurgeSiteCache::dispatch($r->id)->afterCommit(); // o site volta ao ar logo
            if ($owner = Owner::of($r)) {
                Mail::to($owner)->send(new RestaurantReactivated($r));
            }
        }
    }
}
