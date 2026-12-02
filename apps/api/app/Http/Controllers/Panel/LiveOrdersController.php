<?php

namespace App\Http\Controllers\Panel;

use App\Enums\OrderStatus;
use App\Events\TableClosed;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\TableSession;
use App\Support\CurrentRestaurant;
use App\Support\LiveOrders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Pedidos ao vivo: vista Sala (mesas) e vista Cozinha (fila de talões). */
class LiveOrdersController extends Controller
{
    public function __construct(private CurrentRestaurant $current, private LiveOrders $live) {}

    public function floor(): Response
    {
        return Inertia::render('orders/Floor', $this->live->floor($this->current->get()));
    }

    public function kitchen(): Response
    {
        return Inertia::render('orders/Kitchen', $this->live->kitchen($this->current->get()));
    }

    public function move(Request $request, Order $order): RedirectResponse
    {
        $restaurant = $this->current->get();
        abort_unless($order->restaurant_id === $restaurant->id, 404);

        $data = $request->validate(['status' => ['required', Rule::enum(OrderStatus::class)]]);
        $to = OrderStatus::from($data['status']);
        $role = $this->current->role();

        if ($to === OrderStatus::Cancelled ? ! $role->canCancelOrders() : ! $role->canMoveOrderTo($to)) {
            abort(403, 'O seu papel na equipa não permite esta ação.');
        }
        if (! $order->status->canMoveTo($to)) {
            return back()->with('error', "O pedido #{$order->number} já mudou de estado. A lista foi atualizada.");
        }

        $order->moveTo($to);

        return back();
    }

    /** Fecha a conta da mesa (paga fora da QMenu até o pagamento estar ligado). A mesa fica livre. */
    public function closeTable(TableSession $session): RedirectResponse
    {
        $restaurant = $this->current->get();
        abort_unless($session->restaurant_id === $restaurant->id, 404);
        abort_if($this->current->role()?->value === 'kitchen', 403, 'A cozinha não fecha contas.');

        if ($session->closed_at === null) {
            $session->update(['closed_at' => now()]);
            TableClosed::dispatch($session);
        }

        return back()->with('success', "Conta da mesa {$session->table->label} fechada.");
    }

    /** A Sala marcou uma chamada do cliente como atendida. Qualquer membro da equipa pode. */
    public function answerCall(Request $request, int $call): RedirectResponse
    {
        $restaurant = $this->current->get();
        $waiterCall = \App\Models\WaiterCall::where('restaurant_id', $restaurant->id)->findOrFail($call);
        if (! $waiterCall->answered_at) {
            $waiterCall->update(['answered_at' => now(), 'answered_by' => $request->user()->id]);
            \App\Events\WaiterCallAnswered::dispatch($waiterCall->load('table'));
        }

        return back();
    }

    /** Balcão: pedidos por confirmar (com a opção ligada). */
    public function counter(): Response
    {
        return Inertia::render('orders/Counter', $this->live->counter($this->current->get()));
    }

    public function accept(Order $order): RedirectResponse
    {
        $this->pendingOrder($order);
        $order->moveTo(OrderStatus::Received); // a cozinha recebe agora

        return back()->with('success', "Pedido #{$order->number} enviado para a cozinha.");
    }

    public function reject(Request $request, Order $order): RedirectResponse
    {
        $reason = trim((string) $request->validate(['reason' => ['required', 'string', 'max:200']], [
            'reason.required' => 'Indique o motivo para o cliente.',
            'reason.max' => 'O motivo é demasiado longo.',
        ])['reason']);
        $this->pendingOrder($order);
        $order->update(['rejection_reason' => $reason]);
        $order->moveTo(OrderStatus::Cancelled);

        return back()->with('success', "Pedido #{$order->number} recusado.");
    }

    /** Ligar ou desligar "confirmar os pedidos no balcão" (dono ou gerente). */
    public function toggleConfirmation(Request $request): RedirectResponse
    {
        abort_unless(in_array($this->current->role()?->value, ['owner', 'manager'], true), 403, 'Só o dono ou o gerente mudam esta opção.');
        $on = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $this->current->get()->update(['confirm_orders' => $on]);

        return back()->with('success', $on ? 'Os pedidos passam a ser confirmados no balcão.' : 'Os pedidos voltam a ir direto para a cozinha.');
    }

    private function pendingOrder(Order $order): void
    {
        abort_unless($order->restaurant_id === $this->current->get()->id, 404);
        abort_unless($this->current->role()?->canConfirmOrders(), 403, 'O seu papel na equipa não permite confirmar pedidos.');
        if ($order->status !== OrderStatus::Pending) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(back()->with('error', "O pedido #{$order->number} já foi tratado. A lista foi atualizada."));
        }
    }

    /** "Pago fora da app": dinheiro, terminal ou MB WAY direto. Tudo o que falta ou uma parte. */
    public function payOutside(Request $request, TableSession $session, \App\Actions\RecordOutsidePayment $record): RedirectResponse
    {
        $restaurant = $this->current->get();
        abort_unless($session->restaurant_id === $restaurant->id, 404);
        abort_if($this->current->role()?->value === 'kitchen', 403, 'A cozinha não regista pagamentos.');
        if ($session->closed_at !== null) {
            return back()->with('error', "A conta da mesa {$session->table->label} já está fechada.");
        }

        $data = $request->validate([
            'method' => ['required', Rule::in(array_keys(\App\Actions\RecordOutsidePayment::METHODS))],
            'amount_cents' => ['nullable', 'integer', 'min:1'],
        ], [
            'method.required' => 'Escolha como foi pago.',
            'method.in' => 'Escolha como foi pago.',
            'amount_cents.*' => 'Indique um valor válido.',
        ]);

        [$payment, $settled] = $record->handle($session, $request->user(), $data['method'], $data['amount_cents'] ?? null);
        $amount = number_format($payment->amount_cents / 100, 2, ',', ' ');

        return back()->with('success', "Mesa {$session->table->label}: pagamento de {$amount} € registado.".($settled ? ' Conta paga.' : ''));
    }

    /** O cliente pagou ao empregado: a Sala confirma que recebeu. */
    public function outsideReceived(Request $request, \App\Models\Payment $payment, \App\Actions\ConfirmOutsidePayment $confirm): RedirectResponse
    {
        $this->outsideRequest($payment);
        $settled = $confirm->received($payment, $request->user());
        $table = $payment->session?->table?->label;

        return back()->with('success', "Mesa {$table}: pagamento confirmado.".($settled ? ' Conta paga.' : ''));
    }

    public function outsideNotReceived(Request $request, \App\Models\Payment $payment, \App\Actions\ConfirmOutsidePayment $confirm): RedirectResponse
    {
        $this->outsideRequest($payment);
        $confirm->notReceived($payment, $request->user());

        return back()->with('success', 'O cliente vai ver que o pagamento não foi confirmado.');
    }

    private function outsideRequest(\App\Models\Payment $payment): void
    {
        abort_unless($payment->restaurant_id === $this->current->get()->id, 404);
        abort_if($this->current->role()?->value === 'kitchen', 403, 'A cozinha não confirma pagamentos.');
    }
}
