<?php

namespace App\Http\Controllers;

use App\Actions\SettlePayment;
use App\Models\Payment;
use App\Models\Restaurant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * Avisos do Stripe sobre as contas ligadas (Connect). Configurar no Stripe um endpoint
 * "Connected accounts" com payment_intent.succeeded, payment_intent.payment_failed,
 * payment_intent.canceled e account.updated, e pôr o segredo em STRIPE_WEBHOOK_SECRET.
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, SettlePayment $settle): Response
    {
        try {
            $event = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'), (string) config('services.stripe.webhook_secret'));
        } catch (SignatureVerificationException|UnexpectedValueException) {
            return response('Assinatura inválida.', 400);
        }

        $object = $event->data->object;

        if (str_starts_with($event->type, 'payment_intent.')) {
            $payment = Payment::where('provider_intent_id', $object->id)->first();
            if ($payment) {
                match ($event->type) {
                    'payment_intent.succeeded' => $settle->succeeded($payment),
                    'payment_intent.payment_failed' => $settle->failed($payment, $object->last_payment_error->message ?? 'O pagamento foi recusado.'),
                    'payment_intent.canceled' => $settle->failed($payment, 'O pagamento foi cancelado ou expirou.'),
                    default => null,
                };
            }
        }

        if ($event->type === 'account.updated') {
            Restaurant::where('stripe_account_id', $object->id)->update(['stripe_charges_enabled' => (bool) $object->charges_enabled]);
        }

        return response('ok');
    }
}
