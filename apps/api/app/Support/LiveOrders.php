<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Enums\ServiceMode;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\TableSession;
use Illuminate\Support\Collection;

/** Dados das vistas Sala e Cozinha do painel. */
class LiveOrders
{
    private const ACTIVE = [OrderStatus::Received, OrderStatus::Preparing, OrderStatus::Ready];

    public function kitchen(Restaurant $restaurant): array
    {
        $orders = Order::with('items', 'table')
            ->where('restaurant_id', $restaurant->id)
            ->whereIn('status', self::ACTIVE)
            ->whereDate('service_date', $this->serviceDate($restaurant))
            ->orderBy('placed_at')
            ->get();

        return [
            'service' => $restaurant->service_mode->value,
            'orders' => $orders->map(fn (Order $o) => $this->order($o))->values(),
        ];
    }

    /** Balcão: pedidos à espera de confirmação, os mais antigos primeiro. */
    public function counter(Restaurant $restaurant): array
    {
        $pending = Order::with('items', 'table')
            ->where('restaurant_id', $restaurant->id)
            ->where('status', OrderStatus::Pending)
            ->orderBy('placed_at')
            ->get();

        return [
            'enabled' => (bool) $restaurant->confirm_orders,
            'pending' => $pending->map(fn (Order $o) => $this->order($o) + ['note' => $o->items->pluck('note')->filter()->values()])->values(),
        ];
    }

    public function floor(Restaurant $restaurant): array
    {
        $sessions = TableSession::with(['orders.items', 'orders.table', 'payments'])
            ->where('restaurant_id', $restaurant->id)
            ->whereNull('closed_at')
            ->get()
            ->keyBy('table_id');

        $tables = $restaurant->tables()->where('is_active', true)->get()->map(function ($table) use ($sessions) {
            /** @var TableSession|null $session */
            $session = $sessions->get($table->id);
            $all = $session?->orders->where('status', '!=', OrderStatus::Cancelled) ?? collect();
            $orders = $all->filter(fn ($o) => $o->status->counts());

            return [
                'id' => $table->id,
                'label' => $table->label,
                'session_id' => $session?->public_id,
                'state' => $this->tableState($all),
                'total_cents' => $orders->sum('total_cents'),
                'remaining_cents' => max(0, (int) $orders->sum('total_cents') - (int) ($session?->payments->where('status', 'succeeded')->sum('amount_cents') ?? 0)),
                'last_order_at' => $orders->max('placed_at')?->toIso8601String(),
                'opened_at' => $session?->opened_at?->toIso8601String(),
            ];
        });

        $today = $this->serviceDate($restaurant);
        $ready = Order::with('items', 'table')
            ->where('restaurant_id', $restaurant->id)
            ->where('status', OrderStatus::Ready)
            ->whereDate('service_date', $today)
            ->orderBy('status_changed_at')
            ->get();

        // Clientes que chamaram o empregado e ainda não foram atendidos.
        $calls = \App\Models\WaiterCall::open()->with('table')->where('restaurant_id', $restaurant->id)->oldest()->get()
            ->map(fn ($c) => ['id' => $c->id, 'table' => $c->table?->label, 'created_at' => $c->created_at->toIso8601String()])
            ->values();

        // Clientes que avisaram pela app que vão pagar ao empregado (à espera de confirmação).
        $paymentRequests = \App\Models\Payment::with('session.table')->where('restaurant_id', $restaurant->id)->where('status', 'awaiting_staff')->oldest()->get()
            ->map(fn ($p) => ['id' => $p->public_id, 'table' => $p->session?->table?->label, 'method' => $p->method, 'amount_cents' => $p->amount_cents, 'created_at' => $p->created_at->toIso8601String()])
            ->values();

        return [
            'service' => $restaurant->service_mode->value,
            'calls' => $calls,
            'payment_requests' => $paymentRequests,
            'tables' => $tables->values(),
            'ready' => $ready->map(fn (Order $o) => $this->order($o))->values(),
            'kpis' => [
                'open_tables' => $tables->where('session_id', '!=', null)->count(),
                'total_tables' => $tables->count(),
                'in_kitchen' => Order::where('restaurant_id', $restaurant->id)->whereDate('service_date', $today)->whereIn('status', [OrderStatus::Received, OrderStatus::Preparing])->count(),
                'open_cents' => $tables->sum('total_cents'),
                'sales_today_cents' => (int) Order::where('restaurant_id', $restaurant->id)
                    ->whereDate('service_date', $today)
                    ->whereNotIn('status', [OrderStatus::Cancelled, OrderStatus::Pending])
                    ->sum('total_cents'),
            ],
        ];
    }

    /** O dia de serviço: a data de hoje no fuso do restaurante. */
    public function serviceDate(Restaurant $restaurant): string
    {
        return now($restaurant->timezone)->toDateString();
    }

    public function order(Order $o): array
    {
        return [
            'id' => $o->public_id,
            'number' => $o->number,
            'status' => $o->status->value,
            'table' => $o->table?->label,
            // Encomenda para levantar: hora e nome de quem vem buscar.
            'pickup' => $o->kind === 'takeaway' ? [
                'time' => $o->pickup_at?->setTimezone($o->restaurant?->timezone ?: 'Europe/Lisbon')->format('H:i'),
                'name' => $o->customer_name,
            ] : null,
            'total_cents' => $o->total_cents,
            'placed_at' => $o->placed_at->toIso8601String(),
            'status_changed_at' => $o->status_changed_at->toIso8601String(),
            'items' => $o->items->map(fn ($i) => [
                'quantity' => $i->quantity,
                'name' => $i->name['pt'],
                'options' => array_map(fn ($opt) => $opt['option']['pt'], $i->options),
                'note' => $i->note,
            ])->values(),
        ];
    }

    /** livre · em curso · pronto · servida */
    private function tableState(Collection $orders): string
    {
        if ($orders->isEmpty()) {
            return 'free';
        }
        if ($orders->contains('status', OrderStatus::Ready)) {
            return 'ready';
        }
        if ($orders->contains(fn ($o) => in_array($o->status, [OrderStatus::Pending, OrderStatus::Received, OrderStatus::Preparing], true))) {
            return 'in_progress';
        }

        return 'served';
    }

    public function isCounter(Restaurant $restaurant): bool
    {
        return $restaurant->service_mode === ServiceMode::Balcao;
    }
}
