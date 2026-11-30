<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Events\TableClosed;
use App\Models\TableSession;
use App\Support\Bill;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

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

        $ids = TableSession::whereNull('closed_at')->where('opened_at', '<', $limit)->pluck('id');

        foreach ($ids as $id) {
            // Bloqueia a conta e volta a ler tudo: um pedido ou pagamento pode ter chegado entretanto.
            $closed = DB::transaction(function () use ($id, $limit) {
                $session = TableSession::whereKey($id)->whereNull('closed_at')->lockForUpdate()->first();
                if (! $session || ! $this->settledAndIdle($session->load('orders.items', 'payments'), $limit)) {
                    return false;
                }
                $session->update(['closed_at' => now()]);

                return true;
            });
            if ($closed) {
                TableClosed::dispatch(TableSession::find($id));
                $count++;
            }
        }

        $this->info("{$count} contas fechadas.");

        return self::SUCCESS;
    }

    private function settledAndIdle(TableSession $session, $limit): bool
    {
        if ($session->orders->contains(fn ($o) => ! in_array($o->status, [OrderStatus::Served, OrderStatus::Cancelled], true))) {
            return false;
        }
        if ($session->payments->contains('status', 'pending')) {
            return false;
        }
        $lastMove = collect([$session->opened_at, $session->orders->max('status_changed_at'), $session->payments->max('updated_at')])->filter()->max();

        return $lastMove < $limit && (new Bill($session))->remainingCents() === 0;
    }
}
