<?php

namespace Database\Seeders;

use App\Actions\PlaceOrder;
use App\Actions\SettlePayment;
use App\Actions\StartPayment;
use App\Enums\OrderStatus;
use App\Jobs\IssueInvoice;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\Table;
use App\Support\TableToken;
use Illuminate\Database\Seeder;

/**
 * Estado inicial de uma apresentação, construído com as ações reais (como se fossem clientes):
 * Taberna — mesa 3 em preparação, mesa 5 pronta, mesa 9 servida por pagar, mesa 12 paga com fatura.
 * Aurora — um pedido ao balcão em preparação.
 */
class DemoStateSeeder extends Seeder
{
    public function run(PlaceOrder $place, StartPayment $start, SettlePayment $settle): void
    {
        $taberna = Restaurant::where('slug', 'taberna')->firstOrFail();
        $aurora = Restaurant::where('slug', 'aurora')->firstOrFail();

        $three = $this->order($place, $taberna, '3', [['Bacalhau à Brás', 2], ['Vinho verde · copo', 2]]);
        $this->moveTo($three, OrderStatus::Preparing);

        $five = $this->order($place, $taberna, '5', [['Polvo à lagareiro', 1]]);
        $this->moveTo($five, OrderStatus::Ready);

        $nine = $this->order($place, $taberna, '9', [['Polvo à lagareiro', 2], ['Arroz doce', 2], ['Vinho verde · copo', 2]]);
        $this->moveTo($nine, OrderStatus::Served);

        $twelve = $this->order($place, $taberna, '12', [['Bacalhau à Brás', 1], ['Vinho verde · copo', 1]]);
        $this->moveTo($twelve, OrderStatus::Served);
        $payment = $start->handle($twelve->session, ['mode' => 'all', 'method' => 'mbway', 'nif' => '503504564', 'tip_cents' => 0])['payment'];
        $settle->succeeded($payment);
        IssueInvoice::dispatchSync($payment->id); // a fatura fica pronta sem depender da fila

        $galao = $this->order($place, $aurora, null, [['Galão', 1], ['Pastel de nata', 2]]);
        $this->moveTo($galao, OrderStatus::Preparing);
    }

    /** @param array<int, array{0: string, 1: int}> $items */
    private function order(PlaceOrder $place, Restaurant $r, ?string $label, array $items): Order
    {
        $table = $label ? Table::where('restaurant_id', $r->id)->where('label', $label)->firstOrFail() : null;

        return $place->handle($r, [
            'table' => $table ? ['label' => $label, 'token' => TableToken::for($table)] : null,
            'items' => array_map(function ($i) use ($r) {
                $dish = $this->dish($r, $i[0]);
                // Nas escolhas obrigatórias, a primeira opção (ex.: acompanhamento do polvo).
                $options = $dish->optionGroups->where('required', true)->map(fn ($g) => $g->options->first()->id)->values()->all();

                return ['dish_id' => $dish->id, 'quantity' => $i[1], 'option_ids' => $options];
            }, $items),
        ]);
    }

    private function dish(Restaurant $r, string $name): Dish
    {
        return Dish::where('restaurant_id', $r->id)->whereJsonContains('name->pt', $name)->firstOrFail();
    }

    private function moveTo(Order $order, OrderStatus $target): void
    {
        foreach ([OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Served] as $step) {
            $order->moveTo($step);
            if ($step === $target) {
                return;
            }
        }
    }
}
