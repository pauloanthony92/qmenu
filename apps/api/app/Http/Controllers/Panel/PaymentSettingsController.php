<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Invoicing\InvoicingManager;
use App\Jobs\IssueInvoice;
use App\Models\Payment;
use App\Payments\PaymentGateway;
use App\Support\CurrentRestaurant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Pagamentos e faturação: ligar o Stripe, o programa de faturação, IVA e faturas por emitir. */
class PaymentSettingsController extends Controller
{
    public function __construct(private CurrentRestaurant $current) {}

    private function restaurant()
    {
        $restaurant = $this->current->get();
        abort_unless(in_array($this->current->role()?->value, ['owner', 'manager'], true), 403, 'Só o dono ou o gerente mudam pagamentos e faturação.');

        return $restaurant;
    }

    public function show(): Response
    {
        $r = $this->restaurant();

        return Inertia::render('settings/Payments', [
            'stripe' => ['connected' => (bool) $r->stripe_account_id, 'charges_enabled' => $r->stripe_charges_enabled, 'simulated' => config('qmenu.payments') === 'fake'],
            'invoicing' => [
                'provider' => $r->invoicing_provider,
                'account' => $r->invoicing_account,
                'has_key' => filled($r->invoicing_api_key),
                'simulated' => config('qmenu.invoicing') === 'fake',
            ],
            'methods' => $r->payment_methods,
            'tips' => $r->tip_percentages,
            'split' => ['equal' => $r->split_equal, 'items' => $r->split_items],
            'categories' => $r->categories()->get()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name['pt'], 'vat_rate' => $c->vat_rate]),
            'pending_invoices' => Payment::where('restaurant_id', $r->id)
                ->whereIn('invoice_status', ['failed', 'pending'])
                ->where('status', 'succeeded')
                ->with('session.table')
                ->latest('paid_at')->limit(20)->get()
                ->map(fn ($p) => [
                    'id' => $p->public_id,
                    'table' => $p->session?->table?->label,
                    'amount_cents' => $p->amount_cents,
                    'status' => $p->invoice_status,
                    'error' => $p->invoice_error,
                    'attempts' => $p->invoice_attempts,
                    'paid_at' => $p->paid_at?->toIso8601String(),
                ]),
        ]);
    }

    /** Cria a conta Stripe do restaurante (se faltar) e envia-o para o registo no Stripe. */
    public function connectStripe(PaymentGateway $gateway): RedirectResponse|\Symfony\Component\HttpFoundation\Response
    {
        $r = $this->restaurant();
        try {
            if (! $r->stripe_account_id) {
                $r->forceFill(['stripe_account_id' => $gateway->createAccount($r)])->saveQuietly();
            }
            $url = $gateway->onboardingUrl($r, route('settings.payments.stripe-return'), route('settings.payments.stripe'));
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Não foi possível abrir o registo no Stripe. Tente outra vez daqui a pouco.');
        }

        return Inertia::location($url);
    }

    public function stripeReturn(PaymentGateway $gateway): RedirectResponse
    {
        $r = $this->restaurant();
        $enabled = $r->stripe_account_id ? rescue(fn () => $gateway->chargesEnabled($r), false) : false;
        $r->forceFill(['stripe_charges_enabled' => $enabled])->saveQuietly();

        return redirect()->route('settings.payments')->with($enabled ? 'success' : 'error', $enabled
            ? 'Stripe ligado. Os clientes já podem pagar pela QMenu.'
            : 'O registo no Stripe ainda não está completo. Volte a abrir o Stripe para terminar.');
    }

    public function updateInvoicing(Request $request, InvoicingManager $invoicing): RedirectResponse
    {
        $r = $this->restaurant();
        $data = $request->validate([
            'provider' => ['required', Rule::in(['invoicexpress', 'moloni'])],
            'account' => ['required_if:provider,invoicexpress', 'nullable', 'string', 'max:80', 'regex:/^[a-z0-9-]+$/'],
            'api_key' => [$r->invoicing_api_key ? 'nullable' : 'required', 'string', 'max:200'],
        ], [
            'account.required_if' => 'Indique o nome da conta do InvoiceXpress.',
            'account.regex' => 'Use só o nome da conta (o que aparece antes de .app.invoicexpress.com).',
            'api_key.required' => 'Cole a chave da API.',
        ]);

        if ($data['provider'] === 'moloni') {
            return back()->withErrors(['provider' => 'A ligação ao Moloni ainda não está disponível. Por agora, use o InvoiceXpress.']);
        }

        $r->forceFill([
            'invoicing_provider' => $data['provider'],
            'invoicing_account' => $data['account'],
            'invoicing_api_key' => $data['api_key'] ?: $r->invoicing_api_key,
        ]);

        try {
            $invoicing->for($r)->check($r);
        } catch (Throwable) {
            return back()->withErrors(['api_key' => 'O InvoiceXpress não aceitou esta conta ou chave. Confirme-as em Definições › API do InvoiceXpress.']);
        }

        $r->saveQuietly();

        return back()->with('success', 'Faturação ligada ao InvoiceXpress.');
    }

    public function updateRules(Request $request): RedirectResponse
    {
        $r = $this->restaurant();
        $data = $request->validate([
            'methods' => ['required', 'array', 'min:1'],
            'methods.*' => [Rule::in(['mbway', 'card', 'wallet', 'waiter'])],
            'tips' => ['array', 'max:3'],
            'tips.*' => ['integer', 'min:1', 'max:30'],
            'split.equal' => ['boolean'],
            'split.items' => ['boolean'],
            'vat' => ['array'],
            'vat.*' => [Rule::in([6, 13, 23])],
        ], ['methods.min' => 'Mantenha pelo menos um método de pagamento.']);

        $r->update([
            'payment_methods' => array_values(array_unique([...$data['methods'], 'waiter'])),
            'tip_percentages' => array_values(array_unique($data['tips'] ?? [])),
            'split_equal' => (bool) ($data['split']['equal'] ?? false),
            'split_items' => (bool) ($data['split']['items'] ?? false),
        ]);
        foreach ($data['vat'] ?? [] as $categoryId => $rate) {
            $r->categories()->whereKey($categoryId)->first()?->update(['vat_rate' => $rate]);
        }

        return back()->with('success', 'Alterações guardadas.');
    }

    public function retryInvoice(Payment $payment): RedirectResponse
    {
        $r = $this->restaurant();
        abort_unless($payment->restaurant_id === $r->id, 404);

        $payment->update(['invoice_status' => 'pending', 'invoice_error' => null]);
        IssueInvoice::dispatch($payment->id);

        return back()->with('success', 'Pedido de emissão enviado outra vez.');
    }
}
