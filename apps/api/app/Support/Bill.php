<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Models\Dish;
use App\Models\Payment;
use App\Models\TableSession;
use Illuminate\Support\Collection;

/**
 * Conta de uma mesa: o que foi pedido, o que já foi pago e o que falta.
 * Cada unidade de cada linha é um "item" que pode ser pago à parte (modo por itens).
 */
class Bill
{
    /** @var Collection<int, array{key: string, name: array, price_cents: int, vat_rate: int, paid: bool}> */
    public Collection $units;

    public int $totalCents;

    public int $paidCents;

    /** Pagamentos a decorrer (ex.: MB WAY à espera de confirmação) reservam a sua parte durante 10 minutos. */
    public int $reservedCents;

    /** @var array<string, true> */
    public array $reservedKeys;

    public function __construct(public TableSession $session)
    {
        $session->loadMissing('orders.items', 'payments');

        $paidKeys = $session->payments->where('status', 'succeeded')->pluck('units')->flatten()->filter()->flip();
        $vat = $this->vatByDish();

        $this->units = $session->orders
            ->filter(fn ($o) => $o->status->counts())
            ->flatMap(fn ($order) => $order->items->flatMap(fn ($item) => collect(range(1, $item->quantity))->map(fn ($n) => [
                'key' => "{$item->id}-{$n}",
                'name' => $item->name,
                'price_cents' => $item->unit_price_cents,
                'vat_rate' => $vat[$item->dish_id] ?? 13,
                'paid' => $paidKeys->has("{$item->id}-{$n}"),
            ])))
            ->values();

        $this->totalCents = (int) $this->units->sum('price_cents');
        $this->paidCents = (int) $session->payments->where('status', 'succeeded')->sum('amount_cents');

        $pending = $session->payments->filter(fn ($p) => ($p->status === 'pending' && $p->created_at >= now()->subMinutes(10)) || $p->status === 'awaiting_staff');
        $this->reservedCents = (int) $pending->sum('amount_cents');
        $this->reservedKeys = $pending->pluck('units')->flatten()->filter()->flip()->map(fn () => true)->all();
    }

    /** Por itens só funciona enquanto ninguém pagou de outra forma (senão não se sabe que pratos já estão pagos). */
    public function itemsSplitAllowed(): bool
    {
        return $this->session->payments->where('status', 'succeeded')->every(fn ($p) => $p->split_mode === 'items');
    }

    /** O que ainda se pode começar a pagar agora (descontando pagamentos a decorrer). */
    public function availableCents(): int
    {
        return max(0, $this->remainingCents() - $this->reservedCents);
    }

    public function remainingCents(): int
    {
        return max(0, $this->totalCents - $this->paidCents);
    }

    /** Valor a pagar conforme o modo de divisão. */
    public function amountFor(string $mode, int $parts = 1, array $unitKeys = []): int
    {
        return match ($mode) {
            'equal' => min($this->availableCents(), (int) ceil($this->totalCents / max(2, $parts))),
            'items' => (int) $this->units->whereIn('key', $unitKeys)->where('paid', false)->reject(fn ($u) => isset($this->reservedKeys[$u['key']]))->sum('price_cents'),
            default => $this->availableCents(),
        };
    }

    /**
     * Linhas para a fatura de um pagamento: no modo por itens, os próprios pratos;
     * nos outros modos, o valor repartido pelas taxas de IVA na proporção da conta.
     *
     * @return array<int, array{name: string, gross_cents: int, vat_rate: int, quantity: int}>
     */
    public function invoiceLines(Payment $payment, string $label): array
    {
        if ($payment->split_mode === 'items') {
            return $this->units->whereIn('key', $payment->units ?? [])
                ->groupBy(fn ($u) => $u['name']['pt'].'|'.$u['price_cents'].'|'.$u['vat_rate'])
                ->map(fn ($g) => ['name' => $g->first()['name']['pt'], 'gross_cents' => $g->first()['price_cents'], 'vat_rate' => $g->first()['vat_rate'], 'quantity' => $g->count()])
                ->values()->all();
        }

        $byRate = $this->units->groupBy('vat_rate')->map(fn ($g) => $g->sum('price_cents'));
        $lines = [];
        $left = $payment->amount_cents;
        $rates = $byRate->keys()->sort()->values();
        foreach ($rates as $i => $rate) {
            $share = $i === $rates->count() - 1 ? $left : (int) round($payment->amount_cents * $byRate[$rate] / max(1, $this->totalCents));
            $left -= $share;
            if ($share > 0) {
                $lines[] = ['name' => "{$label} (IVA {$rate}%)", 'gross_cents' => $share, 'vat_rate' => (int) $rate, 'quantity' => 1];
            }
        }

        return $lines;
    }

    /** Linhas da fatura de uma encomenda paga online (cada prato com o IVA da sua categoria). */
    public static function orderLines(\App\Models\Order $order): array
    {
        $vat = Dish::whereIn('dishes.id', $order->items->pluck('dish_id')->filter()->unique())
            ->join('categories', 'categories.id', '=', 'dishes.category_id')
            ->pluck('categories.vat_rate', 'dishes.id');

        return $order->items->map(fn ($i) => [
            'name' => $i->name['pt'],
            'gross_cents' => $i->unit_price_cents,
            'vat_rate' => (int) ($vat[$i->dish_id] ?? 13),
            'quantity' => $i->quantity,
        ])->values()->all();
    }

    private function vatByDish(): array
    {
        $dishIds = $this->session->orders->flatMap->items->pluck('dish_id')->filter()->unique();

        return Dish::whereIn('dishes.id', $dishIds)
            ->join('categories', 'categories.id', '=', 'dishes.category_id')
            ->pluck('categories.vat_rate', 'dishes.id')
            ->all();
    }
}
