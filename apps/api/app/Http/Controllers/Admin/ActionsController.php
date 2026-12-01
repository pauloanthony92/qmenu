<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminActions;
use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Botões da ficha do restaurante e da equipa, na área do super admin. */
class ActionsController extends Controller
{
    public function __construct(private AdminActions $actions) {}

    private function reason(Request $request): string
    {
        return trim($request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.*' => 'Indique o motivo.'])['reason']);
    }

    public function suspend(Request $request, Restaurant $restaurant): RedirectResponse
    {
        $this->actions->suspend($request->user(), $restaurant, $this->reason($request));

        return back()->with('success', "{$restaurant->name} suspenso. A cobrança fica em pausa.");
    }

    public function reactivate(Request $request, Restaurant $restaurant): RedirectResponse
    {
        $this->actions->reactivate($request->user(), $restaurant);

        return back()->with('success', "{$restaurant->name} reativado.");
    }

    public function offline(Request $request, Restaurant $restaurant): RedirectResponse
    {
        $this->actions->takeOffline($request->user(), $restaurant, $this->reason($request));

        return back()->with('success', "O menu de {$restaurant->name} saiu do ar.");
    }

    public function online(Request $request, Restaurant $restaurant): RedirectResponse
    {
        $this->actions->bringOnline($request->user(), $restaurant);

        return back()->with('success', "O menu de {$restaurant->name} voltou ao ar.");
    }

    public function extendTrial(Request $request, Restaurant $restaurant): RedirectResponse
    {
        $days = (int) $request->validate(['days' => ['required', 'integer', 'between:1,90']], ['days.*' => 'Entre 1 e 90 dias.'])['days'];
        $this->actions->extendTrial($request->user(), $restaurant, $days);

        return back()->with('success', "Mais {$days} dias grátis para {$restaurant->name}.");
    }

    public function exempt(Request $request, Restaurant $restaurant): RedirectResponse
    {
        $this->actions->exempt($request->user(), $restaurant);

        return back()->with('success', "{$restaurant->name} isento da mensalidade.");
    }

    public function unexempt(Request $request, Restaurant $restaurant): RedirectResponse
    {
        $this->actions->unexempt($request->user(), $restaurant);

        return back()->with('success', "Isenção de {$restaurant->name} retirada.");
    }

    public function invoiceIssued(Request $request, SubscriptionInvoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'number' => ['required', 'string', 'max:60'],
            'atcud' => ['nullable', 'string', 'max:80'],
            'url' => ['nullable', 'url', 'max:255'],
        ], ['number.required' => 'Indique o número da fatura.']);
        $this->actions->markInvoiceIssued($request->user(), $invoice, $data['number'], $data['atcud'] ?? null, $data['url'] ?? null);

        return back()->with('success', "Fatura {$data['number']} marcada como emitida e enviada ao dono.");
    }

    public function block(Request $request, User $user): RedirectResponse
    {
        $reason = $this->reason($request);
        $this->actions->block($request->user(), $user, $reason);

        return back()->with('success', "{$user->name} bloqueado.");
    }

    public function unblock(Request $request, User $user): RedirectResponse
    {
        $this->actions->unblock($request->user(), $user);

        return back()->with('success', "{$user->name} desbloqueado.");
    }
}
