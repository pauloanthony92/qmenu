<?php

namespace App\Console\Commands;

use App\Billing\BillingStatus;
use App\Billing\Owner;
use App\Jobs\PurgeSiteCache;
use App\Mail\GoingOfflineSoon;
use App\Mail\RestaurantSuspended;
use App\Mail\TrialEnded;
use App\Mail\TrialEndingSoon;
use App\Models\Restaurant;
use Illuminate\Console\Command;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

/**
 * Mensalidades (a cada hora): avisos do fim do período grátis, suspensão sem pagamento
 * e saída do ar ao fim de 30 dias suspenso. Cada aviso sai uma só vez por ciclo.
 */
class BillingHousekeeping extends Command
{
    protected $signature = 'qmenu:mensalidades';

    protected $description = 'Avisos, suspensões e saídas do ar das mensalidades';

    public function handle(): int
    {
        // Restaurantes travados pela QMenu ficam de fora: só o admin os mexe (e a cobrança está em pausa).
        Restaurant::where('billing_exempt', false)->whereNull('offline_at')->whereNull('admin_suspended_at')->whereNull('admin_offline_at')->each(function (Restaurant $r) {
            if ($r->suspended_at === null) {
                $this->beforeSuspension($r);
            } else {
                $this->whileSuspended($r);
            }
        });

        return self::SUCCESS;
    }

    private function beforeSuspension(Restaurant $r): void
    {
        $status = $r->subscription_status;

        // Período grátis sem cartão.
        if ($status === null && $r->trial_ends_at) {
            if ($r->trial_ends_at->isPast()) {
                $this->suspend($r, new TrialEnded($r));

                return;
            }
            $days = BillingStatus::trialDaysLeft($r);
            if ($days !== null && $days <= 1) {
                $this->noticeOnce($r, 'trial_last', new TrialEndingSoon($r, $days));
            } elseif ($days !== null && $days <= 4) {
                $this->noticeOnce($r, 'trial_soon', new TrialEndingSoon($r, $days));
            }

            return;
        }

        // Cartão registado mas a cobrança nunca chegou (subscrição incompleta, webhook em falta): pagamento em falta.
        if ($status === 'active' && $r->paid_until && $r->paid_until->lt(now()->subDays(3))) {
            $r->update(['subscription_status' => 'past_due', 'past_due_since' => $r->paid_until]);
            $r->refresh();
            $status = 'past_due';
        }

        // Pagamento falhado sem resolução há 7 dias.
        if ($status === 'past_due' && $r->past_due_since && $r->past_due_since->lte(now()->subDays(7))) {
            $this->suspend($r, new RestaurantSuspended($r));

            return;
        }

        // Cancelado: funciona até ao fim do mês pago.
        if ($status === 'canceled' && (! $r->paid_until || $r->paid_until->isPast())) {
            $this->suspend($r, new RestaurantSuspended($r));
        }
    }

    private function whileSuspended(Restaurant $r): void
    {
        if ($r->suspended_at->lte(now()->subDays(30))) {
            $r->update(['offline_at' => now()]);
            PurgeSiteCache::dispatch($r->id);
            $this->line("Fora do ar: {$r->name}");

            return;
        }
        if ($r->suspended_at->lte(now()->subDays(23))) {
            $this->noticeOnce($r, 'offline_soon', new GoingOfflineSoon($r));
        }
    }

    private function suspend(Restaurant $r, Mailable $mail): void
    {
        $r->update(['suspended_at' => now()]);
        PurgeSiteCache::dispatch($r->id); // o site deixa de aceitar pedidos logo
        $this->send($r, $mail);
        $this->line("Suspenso: {$r->name}");
    }

    private function noticeOnce(Restaurant $r, string $key, Mailable $mail): void
    {
        $sent = $r->billing_notices ?? [];
        if (isset($sent[$key])) {
            return;
        }
        $r->update(['billing_notices' => $sent + [$key => now()->toIso8601String()]]);
        $this->send($r, $mail);
    }

    private function send(Restaurant $r, Mailable $mail): void
    {
        if ($owner = Owner::of($r)) {
            Mail::to($owner)->send($mail);
        }
    }
}
