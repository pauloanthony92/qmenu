<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Events\TableClosed;
use App\Models\TableSession;
use App\Support\Bill;
use Illuminate\Console\Command;

/**
 * Fecha as contas de mesa sem nada por pagar, com todos os pedidos servidos ou cancelados
 * e sem movimento há 30 minutos. Contas com valor em falta nunca fecham sozinhas.
 */
class CloseSettledSessions extends Command
{
    protected $signature = 'qmenu:fechar-contas';

    protected $description = 'Fecha as contas de mesa saldadas e paradas há 30 minutos';

    public function handle(): int
    {
        $limit = now()->subMinutes(30);
        $count = 0;

        TableSession::with('orders.items', 'payments')->whereNull('closed_at')->where('opened_at', '<', $limit)
            ->each(function (TableSession $session) use ($limit, &$count) {
                if ($session->orders->contains(fn ($o) => ! in_array($o->status, [OrderStatus::Served, OrderStatus::Cancelled], true))) {
                    return;
                }
                if ($session->payments->contains('status', 'pending')) {
                    return;
                }
                $lastMove = collect([$session->opened_at, $session->orders->max('status_changed_at'), $session->payments->max('updated_at')])->filter()->max();
                if ($lastMove >= $limit || (new Bill($session))->remainingCents() > 0) {
                    return;
                }

                $session->update(['closed_at' => now()]);
                TableClosed::dispatch($session);
                $count++;
            });

        $this->info("{$count} contas fechadas.");

        return self::SUCCESS;
    }
}
