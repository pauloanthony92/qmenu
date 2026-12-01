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
}
