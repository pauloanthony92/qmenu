<?php

namespace App\Admin;

use App\Billing\BillingGateway;
use App\Billing\Owner;
use App\Jobs\PurgeSiteCache;
use App\Mail\Admin;
use App\Mail\SubscriptionInvoiceIssued;
use App\Models\Restaurant;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Ações do super admin. Cada uma: fala primeiro com o Stripe (se falhar, nada muda),
 * grava, regista em admin_actions, limpa a cache do site quando o muda e avisa por email.
 */
class AdminActions
{
    public function __construct(private BillingGateway $billing) {}

    public function suspend(User $admin, Restaurant $r, string $reason): void
    {
        $this->stripe(fn () => $r->admin_offline_at === null && $this->billing->pauseCollection($r));
        $this->apply($admin, $r, 'restaurant.suspend', $reason, ['admin_suspended_at' => now(), 'admin_suspended_reason' => $reason], new Admin\RestaurantSuspendedByQMenu($r->name, $reason));
    }

    public function reactivate(User $admin, Restaurant $r): void
    {
        $this->stripe(fn () => $r->admin_offline_at === null && $this->billing->resumeCollection($r));
        $this->apply($admin, $r, 'restaurant.reactivate', null, ['admin_suspended_at' => null, 'admin_suspended_reason' => null], new Admin\RestaurantReactivatedByQMenu($r->name));
    }

    public function takeOffline(User $admin, Restaurant $r, string $reason): void
    {
        $this->stripe(fn () => $r->admin_suspended_at === null && $this->billing->pauseCollection($r));
        $this->apply($admin, $r, 'restaurant.offline', $reason, ['admin_offline_at' => now(), 'admin_offline_reason' => $reason], new Admin\RestaurantOfflineByQMenu($r->name, $reason));
    }

    public function bringOnline(User $admin, Restaurant $r): void
    {
        $this->stripe(fn () => $r->admin_suspended_at === null && $this->billing->resumeCollection($r));
        $this->apply($admin, $r, 'restaurant.online', null, ['admin_offline_at' => null, 'admin_offline_reason' => null], new Admin\RestaurantOnlineByQMenu($r->name));
    }

    public function extendTrial(User $admin, Restaurant $r, int $days): void
    {
        if ($r->stripe_subscription_id !== null) {
            throw ValidationException::withMessages(['action' => 'O dono já tem cartão: gerir no Stripe.']);
        }
        $from = $r->trial_ends_at && $r->trial_ends_at->isFuture() ? $r->trial_ends_at : now();
        $until = $from->copy()->addDays($days);
        // Suspenso ou fora do ar pela mensalidade (período grátis acabado): volta a funcionar.
        $this->apply($admin, $r, 'restaurant.extend_trial', null,
            ['trial_ends_at' => $until, 'suspended_at' => null, 'offline_at' => null, 'billing_notices' => null],
            new Admin\TrialExtended($r->name, null, ['until' => $until->locale('pt_PT')->translatedFormat('j \d\e F')]),
            ['days' => $days, 'until' => $until->toIso8601String()]);
    }

    public function exempt(User $admin, Restaurant $r): void
    {
        $this->stripe(fn () => $this->billing->cancelAtPeriodEnd($r));
        $this->apply($admin, $r, 'restaurant.exempt', null, ['billing_exempt' => true], new Admin\RestaurantExempted($r->name));
    }

    public function unexempt(User $admin, Restaurant $r): void
    {
        $this->apply($admin, $r, 'restaurant.unexempt', null, ['billing_exempt' => false], new Admin\RestaurantUnexempted($r->name));
    }

    public function markInvoiceIssued(User $admin, SubscriptionInvoice $invoice, string $number, ?string $atcud, ?string $url): void
    {
        DB::transaction(function () use ($admin, $invoice, $number, $atcud, $url) {
            $invoice->update(['status' => 'issued', 'number' => $number, 'atcud' => $atcud, 'url' => $url, 'error' => null]);
            AdminLog::record($admin, 'invoice.manual', $invoice->restaurant, data: ['invoice_id' => $invoice->id, 'number' => $number]);
        });
        if ($owner = Owner::of($invoice->restaurant)) {
            Mail::to($owner)->send(new SubscriptionInvoiceIssued($invoice->fresh('restaurant')));
        }
    }

    public function block(User $admin, User $person, string $reason): void
    {
        if ($person->is_super_admin || $person->is($admin)) {
            throw ValidationException::withMessages(['action' => 'Não é possível bloquear um super admin.']);
        }
        DB::transaction(function () use ($admin, $person, $reason) {
            $person->forceFill(['blocked_at' => now(), 'blocked_reason' => $reason])->save();
            AdminLog::record($admin, 'user.block', user: $person, reason: $reason);
        });
        Mail::to($person)->send(new Admin\AccountBlocked($person->name, $reason));
    }

    public function unblock(User $admin, User $person): void
    {
        DB::transaction(function () use ($admin, $person) {
            $person->forceFill(['blocked_at' => null, 'blocked_reason' => null])->save();
            AdminLog::record($admin, 'user.unblock', user: $person);
        });
        Mail::to($person)->send(new Admin\AccountUnblocked($person->name));
    }

    /** O Stripe primeiro: se falhar, a ação não se aplica (nunca suspenso e a cobrar, nem isento e a pagar). */
    private function stripe(callable $call): void
    {
        try {
            $call();
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['action' => 'O Stripe não respondeu. Nada foi alterado.']);
        }
    }

    private function apply(User $admin, Restaurant $r, string $action, ?string $reason, array $changes, Mailable $mail, array $data = []): void
    {
        DB::transaction(function () use ($admin, $r, $action, $reason, $changes, $data) {
            $r->forceFill($changes)->save();
            AdminLog::record($admin, $action, $r, reason: $reason, data: $data);
        });
        PurgeSiteCache::dispatch($r->id)->afterCommit();
        if ($owner = Owner::of($r)) {
            Mail::to($owner)->send($mail);
        }
    }
}
