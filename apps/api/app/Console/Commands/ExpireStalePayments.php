<?php

namespace App\Console\Commands;

use App\Events\PaymentUpdated;
use App\Models\Payment;
use Illuminate\Console\Command;

/** Pagamentos que ficaram à espera (ex.: MB WAY nunca confirmado) passam a cancelados ao fim de 15 minutos. */
class ExpireStalePayments extends Command
{
    protected $signature = 'qmenu:expirar-pagamentos';

    protected $description = 'Cancela os pagamentos pendentes há mais de 15 minutos';

    public function handle(): int
    {
        $count = 0;
        Payment::where('status', 'pending')
            ->where('created_at', '<', now()->subMinutes(15))
            ->each(function (Payment $payment) use (&$count) {
                // Só muda se ninguém o confirmou entretanto.
                $changed = Payment::whereKey($payment->id)->where('status', 'pending')
                    ->update(['status' => 'cancelled', 'failure_reason' => 'O pagamento não foi confirmado a tempo.', 'updated_at' => now()]);
                if ($changed) {
                    $count++;
                    PaymentUpdated::dispatch($payment->fresh());
                }
            });

        $this->info("{$count} pagamentos expirados.");

        return self::SUCCESS;
    }
}
