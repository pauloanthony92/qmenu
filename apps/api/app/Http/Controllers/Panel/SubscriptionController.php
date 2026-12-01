<?php

namespace App\Http\Controllers\Panel;

use App\Billing\BillingGateway;
use App\Billing\BillingStatus;
use App\Billing\HandlePaidInvoice;
use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Support\CurrentRestaurant;
use App\Support\Nif;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

/** Mensalidade da QMenu: estado, dados de faturação, cartão e faturas. Só o dono. */
class SubscriptionController extends Controller
{
    public function __construct(private CurrentRestaurant $current) {}

    private function restaurant(): Restaurant
    {
        $restaurant = $this->current->get();
        abort_unless($this->isOwner(), 403, 'Só o dono gere a mensalidade.');

        return $restaurant;
    }

    private function isOwner(): bool
    {
        return $this->current->role()?->value === 'owner';
    }

    /** Todos na equipa veem o estado (quando está suspenso, é aqui que o painel os traz); só o dono age. */
    public function show(BillingGateway $gateway): Response
    {
        $r = $this->current->get();

        return Inertia::render('restaurant/Subscription', [
            'can_manage' => $this->isOwner(),
            'subscription' => [
                'state' => $r->admin_suspended_at ? 'admin_suspended' : BillingStatus::for($r)->value,
                'support_email' => config('qmenu.support_email'),
                'trial_days_left' => BillingStatus::trialDaysLeft($r),
                'trial_ends_at' => $r->trial_ends_at?->toIso8601String(),
                'paid_until' => $r->paid_until?->toIso8601String(),
                'canceled' => $r->subscription_status === 'canceled',
                'has_card' => $this->hasLiveSubscription($r),
                'price' => BillingStatus::price($r),
                'vat_rate' => BillingStatus::vatRate($r),
                'simulated' => $gateway->simulated(),
            ],
            'details' => [
                'legal_name' => $r->legal_name ?? '',
                'nif' => $r->nif ?? '',
                'billing_address' => $r->billing_address ?? '',
                'billing_postcode' => $r->billing_postcode ?? '',
                'billing_city' => $r->billing_city ?? '',
                'billing_region' => $r->billing_region ?? 'continente',
            ],
            'invoices' => $r->subscriptionInvoices()->latest('id')->limit(24)->get()->map(fn ($i) => [
                    'id' => $i->id, 'period' => $i->period_start->locale('pt_PT')->translatedFormat('F Y'), 'status' => $i->status,
                    'number' => $i->number, 'url' => $i->url, 'total_cents' => $i->net_cents + $i->vat_cents,
                ])->values(),
        ]);
    }

    public function updateDetails(Request $request): RedirectResponse
    {
        $r = $this->restaurant();
        $validator = Validator::make($request->all(), [
            'legal_name' => ['required', 'string', 'max:120'],
            'nif' => ['required', 'string'],
            'billing_address' => ['required', 'string', 'max:160'],
            'billing_postcode' => ['required', 'regex:/^\d{4}-\d{3}$/'],
            'billing_city' => ['required', 'string', 'max:80'],
            'billing_region' => ['required', 'in:continente,madeira,acores'],
        ], [
            'legal_name.required' => 'Indique o nome fiscal (o que vai na fatura).',
            'billing_address.required' => 'Indique a morada fiscal.',
            'billing_postcode.*' => 'Use o formato 1234-567.',
            'billing_city.required' => 'Indique a localidade.',
        ]);
        $validator->after(function ($v) use ($request) {
            if ($request->filled('nif') && ! Nif::valid((string) $request->input('nif'))) {
                $v->errors()->add('nif', 'Este NIF não é válido. Confirme os 9 dígitos.');
            }
        });
        $r->update($validator->validate());

        return back()->with('success', 'Dados de faturação guardados.');
    }

    public function addCard(BillingGateway $gateway): RedirectResponse|HttpResponse
    {
        $r = $this->restaurant();
        if (! $r->legal_name || ! $r->billing_address || ! $r->billing_postcode || ! $r->billing_city || ! $r->nif) {
            return back()->withErrors(['legal_name' => 'Preencha os dados de faturação antes de adicionar o cartão.']);
        }

        // Já há uma subscrição viva: trocar o cartão no Portal, nunca criar uma segunda (cobraria duas vezes).
        if ($this->hasLiveSubscription($r)) {
            return $this->manage($gateway);
        }

        // A primeira cobrança só acontece quando o período grátis acaba. O Stripe exige pelo menos 48 h:
        // nas últimas horas do período grátis, o dono ganha um pouco mais de tempo (nunca é cobrado antes).
        $trialEnd = null;
        if ($r->trial_ends_at && $r->trial_ends_at->isFuture()) {
            $trialEnd = max($r->trial_ends_at->getTimestamp(), now()->addHours(49)->getTimestamp());
        }

        try {
            $url = $gateway->checkoutUrl($r, $trialEnd, url('/mensalidade/voltar'), url('/mensalidade'));
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Não foi possível abrir a página de pagamento. Tente de novo dentro de momentos.');
        }

        return $gateway->simulated() ? redirect($url) : Inertia::location($url);
    }

    private function hasLiveSubscription(Restaurant $r): bool
    {
        return in_array($r->subscription_status, ['active', 'past_due'], true)
            && ($r->stripe_subscription_id !== null || config('qmenu.billing.driver') === 'fake');
    }

    public function manage(BillingGateway $gateway): RedirectResponse|HttpResponse
    {
        $r = $this->restaurant();
        try {
            $url = $gateway->portalUrl($r, url('/mensalidade'));
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Não foi possível abrir a gestão do cartão. Tente de novo dentro de momentos.');
        }

        return $gateway->simulated() ? redirect($url) : Inertia::location($url);
    }

    /** Volta do Checkout. No modo simulado, ativa logo; no real, a ativação chega pelo webhook. */
    public function return(Request $request, BillingGateway $gateway): RedirectResponse
    {
        $r = $this->restaurant();
        if ($gateway->simulated() && $request->boolean('simulado')) {
            if ($r->trial_ends_at && $r->trial_ends_at->isFuture()) {
                // Ainda no período grátis: o cartão fica registado; a primeira cobrança é no fim do período.
                $r->update(['subscription_status' => 'active', 'paid_until' => $r->trial_ends_at]);
            } else {
                // Cobrança simulada agora, pelo mesmo caminho que o webhook do Stripe. Um id por mês: voltar a abrir não cobra outra vez.
                $start = now()->toImmutable();
                app(HandlePaidInvoice::class)->handle($r, 'sim_'.$r->id.'_'.$start->format('Ym'), $start, $start->addMonth());
            }

            return redirect('/mensalidade')->with('success', 'Modo de demonstração: mensalidade ativa (sem cobrança real).');
        }

        return redirect('/mensalidade')->with('success', 'Cartão adicionado. A mensalidade fica ativa dentro de momentos.');
    }
}
