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
    /**
     * @param  array{net: int, vat: int, rate: int}|null  $charged  o que o Stripe cobrou (a fatura certifica isto); null = preço da configuração
     */
    public function handle(Restaurant $r, string $stripeInvoiceId, CarbonImmutable $periodStart, CarbonImmutable $periodEnd, ?array $charged = null): void
    {
        if (SubscriptionInvoice::where('stripe_invoice_id', $stripeInvoiceId)->exists()) {
            return; // aviso repetido
        }

        $wasBlocked = $r->suspended_at !== null || $r->offline_at !== null;
        $price = BillingStatus::price($r);
        $charged ??= ['net' => $price['net'], 'vat' => $price['vat'], 'rate' => BillingStatus::vatRate($r)];

        try {
            $invoice = DB::transaction(function () use ($r, $stripeInvoiceId, $periodStart, $periodEnd, $charged) {
                $invoice = SubscriptionInvoice::create([
                    'restaurant_id' => $r->id,
                    'stripe_invoice_id' => $stripeInvoiceId,
                    'period_start' => $periodStart,
                    'net_cents' => $charged['net'],
                    'vat_rate' => $charged['rate'],
                    'vat_cents' => $charged['vat'],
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

        // Mensalidade simulada com faturação real: nunca emitir uma fatura certificada de dinheiro que não entrou.
        if (config('qmenu.billing.driver') === 'fake' && config('qmenu.invoicing') !== 'fake') {
            $invoice->update(['status' => 'failed', 'error' => 'Mensalidade simulada: fatura não emitida.']);
        } else {
            IssueSubscriptionInvoice::dispatch($invoice->id)->afterCommit();
        }

        if ($wasBlocked) {
            PurgeSiteCache::dispatch($r->id)->afterCommit(); // o site volta ao ar logo
            if ($owner = Owner::of($r)) {
                Mail::to($owner)->send(new RestaurantReactivated($r));
            }
        }
    }
}
