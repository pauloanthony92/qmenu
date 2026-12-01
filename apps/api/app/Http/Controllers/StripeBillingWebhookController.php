<?php

namespace App\Http\Controllers;

use App\Billing\HandlePaidInvoice;
use App\Billing\Owner;
use App\Mail\PaymentFailed;
use App\Models\Restaurant;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * Avisos do Stripe Billing (conta da QMenu) sobre as mensalidades. Configurar no Stripe um endpoint
 * com checkout.session.completed, invoice.paid, invoice.payment_failed e customer.subscription.deleted,
 * e pôr o segredo em QMENU_BILLING_WEBHOOK_SECRET.
 */
class StripeBillingWebhookController extends Controller
{
    public function __invoke(Request $request, HandlePaidInvoice $paid): Response
    {
        try {
            $event = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'), (string) config('qmenu.billing.stripe_webhook_secret'));
        } catch (SignatureVerificationException|UnexpectedValueException) {
            return response('Assinatura inválida.', 400);
        }

        $o = $event->data->object;
        $byCustomer = fn () => isset($o->customer) ? Restaurant::where('stripe_customer_id', $o->customer)->first() : null;

        switch ($event->type) {
            case 'checkout.session.completed':
                $r = Restaurant::find((int) ($o->metadata->restaurant_id ?? 0)) ?? $byCustomer();
                $r?->update([
                    'stripe_customer_id' => $o->customer ?? $r->stripe_customer_id,
                    'stripe_subscription_id' => $o->subscription ?? $r->stripe_subscription_id,
                    'subscription_status' => 'active',
                    'paid_until' => $r->paid_until ?? ($r->trial_ends_at?->isFuture() ? $r->trial_ends_at : null),
                ]);
                break;

            case 'invoice.paid':
                $r = $byCustomer();
                $line = $o->lines->data[0] ?? null;
                if ($r && ($o->amount_paid ?? 0) > 0 && $line) {
                    // A fatura da QMenu certifica o que o Stripe cobrou (base e IVA desta fatura).
                    $total = (int) ($o->total ?? $o->amount_paid);
                    $net = isset($o->total_excluding_tax) ? (int) $o->total_excluding_tax : 0;
                    $charged = $net > 0 && $net <= $total
                        ? ['net' => $net, 'vat' => $total - $net, 'rate' => (int) round(($total - $net) * 100 / $net)]
                        : null;
                    $paid->handle(
                        $r,
                        $o->id,
                        CarbonImmutable::createFromTimestamp($line->period->start),
                        CarbonImmutable::createFromTimestamp($line->period->end),
                        $charged,
                    );
                }
                break;

            case 'invoice.payment_failed':
                if ($r = $byCustomer()) {
                    $r->update(['subscription_status' => 'past_due', 'past_due_since' => $r->past_due_since ?? now()]);
                    if ($owner = Owner::of($r)) {
                        Mail::to($owner)->send(new PaymentFailed($r));
                    }
                }
                break;

            case 'customer.subscription.deleted':
                // Fica ativo até ao fim do mês pago; o comando qmenu:mensalidades suspende depois.
                // Só a subscrição atual: apagar uma antiga não cancela a que está a ser paga.
                $r = $byCustomer();
                if ($r && ($r->stripe_subscription_id === null || $r->stripe_subscription_id === $o->id)) {
                    $r->update(['subscription_status' => 'canceled']);
                }
                break;
        }

        return response('ok');
    }
}
