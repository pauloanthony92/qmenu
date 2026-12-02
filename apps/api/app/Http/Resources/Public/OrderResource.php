<?php

namespace App\Http\Resources\Public;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Order $resource */
class OrderResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $o = $this->resource;

        return [
            'id' => $o->public_id,
            'number' => $o->number,
            'status' => $o->status->value,
            'rejection_reason' => $o->rejection_reason,
            'table' => $o->table?->label,
            'session_id' => $o->session?->public_id,
            'kind' => $o->kind,
            'pickup' => $o->isTakeaway() ? [
                'at' => $o->pickup_at?->toIso8601String(),
                'name' => $o->customer_name,
                'pay_online' => $o->pay_online,
                'paid' => $o->pay_online && $o->status !== \App\Enums\OrderStatus::AwaitingPayment && $o->status !== \App\Enums\OrderStatus::Cancelled,
            ] : null,
            'total_cents' => $o->total_cents,
            'placed_at' => $o->placed_at->toIso8601String(),
            'status_changed_at' => $o->status_changed_at->toIso8601String(),
            'items' => $o->items->map(fn ($i) => [
                'dish_id' => $i->dish_id,
                'name' => $i->name,
                'quantity' => $i->quantity,
                'unit_price_cents' => $i->unit_price_cents,
                'line_total_cents' => $i->line_total_cents,
                'options' => array_map(fn ($opt) => ['group' => $opt['group'], 'option' => $opt['option'], 'extra_cents' => $opt['extra_cents']], $i->options),
                'note' => $i->note,
            ])->values()->all(),
        ];
    }
}
