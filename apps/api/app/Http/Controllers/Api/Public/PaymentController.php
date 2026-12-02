<?php

namespace App\Http\Controllers\Api\Public;

use App\Actions\SettlePayment;
use App\Actions\StartPayment;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\TableSession;
use App\Payments\PaymentGateway;
use App\Support\Bill;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    /** Conta da mesa para o ecrã "A conta": itens, pago, em falta e regras de divisão. */
    public function bill(TableSession $session): JsonResponse
    {
        $bill = new Bill($session);
        $r = $session->restaurant;

        return response()->json([
            'id' => $session->public_id,
            'table' => $session->table->label,
            'open' => $session->closed_at === null,
            'total_cents' => $bill->totalCents,
            'paid_cents' => $bill->paidCents,
            'remaining_cents' => $bill->remainingCents(),
            'available_cents' => $bill->availableCents(),
            'units' => $bill->units->map(fn ($u) => [
                'key' => $u['key'],
                'name' => $u['name'],
                'price_cents' => $u['price_cents'],
                'paid' => $u['paid'],
                'reserved' => isset($bill->reservedKeys[$u['key']]),
            ])->values(),
            'split' => ['equal' => $r->split_equal, 'items' => $r->split_items && $bill->itemsSplitAllowed()],
            'tip_percentages' => $r->tip_percentages,
            'methods' => array_values(array_intersect(StartPayment::METHODS, $r->payment_methods)),
            'waiter' => in_array('waiter', $r->payment_methods, true),
            'online' => $r->stripe_charges_enabled || config('qmenu.payments') === 'fake',
        ]);
    }

    public function store(Request $request, TableSession $session, StartPayment $start, PaymentGateway $gateway): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(['all', 'equal', 'items'])],
            'parts' => ['required_if:mode,equal', 'integer', 'min:2', 'max:20'],
            'units' => ['required_if:mode,items', 'array', 'max:200'],
            'units.*' => ['string', 'max:40'],
            'tip_cents' => ['nullable', 'integer', 'min:0'],
            'nif' => ['nullable', 'string', 'size:9'],
            'email' => ['nullable', 'email:rfc', 'max:120'],
            'method' => ['required', 'string'],
        ], [
            'units.required_if' => 'Escolha pelo menos um item.',
            'nif.size' => 'O NIF tem 9 dígitos.',
            'email.email' => 'Escreva um email completo, por exemplo nome@exemplo.pt.',
        ]);

        ['payment' => $payment, 'client_secret' => $secret] = $start->handle($session->load('restaurant', 'table'), $data);

        return response()->json([
            'id' => $payment->public_id,
            'amount_cents' => $payment->amount_cents,
            'tip_cents' => $payment->tip_cents,
            'client_secret' => $secret,
            'gateway' => $gateway->clientConfig($session->restaurant),
        ], 201);
    }

    /** "Vou pagar ao empregado": dinheiro ou terminal; a Sala confirma. */
    public function outside(Request $request, TableSession $session, \App\Actions\RequestOutsidePayment $request_): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(['all', 'equal', 'items'])],
            'parts' => ['required_if:mode,equal', 'integer', 'min:2', 'max:20'],
            'units' => ['required_if:mode,items', 'array', 'max:200'],
            'units.*' => ['string', 'max:40'],
            'method' => ['required', 'string'],
        ], ['units.required_if' => 'Escolha pelo menos um item.']);

        $payment = $request_->handle($session->load('restaurant', 'table'), $data);

        return response()->json($this->present($payment->fresh()), 201);
    }

    /** Pagar online uma encomenda (MB WAY ou cartão). */
    public function order(Request $request, \App\Models\Order $order, \App\Actions\StartOrderPayment $start, PaymentGateway $gateway): JsonResponse
    {
        $data = $request->validate([
            'nif' => ['nullable', 'string', 'size:9'],
            'email' => ['nullable', 'email:rfc', 'max:120'],
            'method' => ['required', 'string'],
        ], [
            'nif.size' => 'O NIF tem 9 dígitos.',
            'email.email' => 'Escreva um email completo, por exemplo nome@exemplo.pt.',
        ]);

        ['payment' => $payment, 'client_secret' => $secret] = $start->handle($order->load('restaurant'), $data);

        return response()->json([
            'id' => $payment->public_id,
            'amount_cents' => $payment->amount_cents,
            'tip_cents' => 0,
            'client_secret' => $secret,
            'gateway' => $gateway->clientConfig($order->restaurant),
        ], 201);
    }

    public function show(Payment $payment): JsonResponse
    {
        return response()->json($this->present($payment));
    }

    /** Só existe com pagamentos simulados: o botão "Simular confirmação" do telemóvel. */
    public function simulate(Request $request, Payment $payment, SettlePayment $settle): JsonResponse
    {
        abort_unless(config('qmenu.payments') === 'fake', 404);
        $request->validate(['result' => ['required', Rule::in(['succeeded', 'failed'])]]);

        $request->input('result') === 'succeeded'
            ? $settle->succeeded($payment)
            : $settle->failed($payment, 'O banco recusou o pagamento (simulação).');

        return response()->json($this->present($payment->fresh()));
    }

    private function present(Payment $p): array
    {
        return [
            'id' => $p->public_id,
            'status' => $p->status,
            'method' => $p->method,
            'amount_cents' => $p->amount_cents,
            'tip_cents' => $p->tip_cents,
            'failure_reason' => $p->failure_reason,
            'paid_at' => $p->paid_at?->toIso8601String(),
            'nif' => $p->nif,
            'email' => $p->email,
            'invoice' => [
                'status' => $p->invoice_status,
                'number' => $p->invoice_number,
                'atcud' => $p->invoice_atcud,
                'url' => $p->invoice_url,
                // Faturas simuladas (modo de demonstração) não têm validade fiscal: o recibo tem de o dizer.
                'simulated' => config('qmenu.invoicing') === 'fake',
            ],
            'remaining_cents' => $p->session ? (new Bill($p->session))->remainingCents() : ($p->status === 'succeeded' ? 0 : $p->amount_cents),
            'order_id' => $p->order?->public_id,
        ];
    }
}
