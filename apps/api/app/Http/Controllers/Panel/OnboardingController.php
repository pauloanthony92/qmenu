<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Jobs\PurgeSiteCache;
use App\Models\Restaurant;
use App\Support\CurrentRestaurant;
use App\Support\OnboardingProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Primeiros passos, publicar e tirar do ar. */
class OnboardingController extends Controller
{
    public function __construct(private CurrentRestaurant $current) {}

    private function restaurant(): Restaurant
    {
        $restaurant = $this->current->get();
        abort_unless(in_array($this->current->role()?->value, ['owner', 'manager'], true), 403, 'Só o dono ou o gerente publicam o menu.');

        return $restaurant;
    }

    public function show(Request $request): Response
    {
        $r = $this->restaurant();

        return Inertia::render('onboarding/FirstSteps', [
            'progress' => OnboardingProgress::for($r, $request->user()),
            'preview_url' => $r->previewUrl(),
            'site_url' => $r->siteUrl(),
        ]);
    }

    public function publish(Request $request): RedirectResponse
    {
        $r = $this->restaurant();
        $progress = OnboardingProgress::for($r, $request->user());
        if (! $progress['can_publish']) {
            return back()->withErrors(['publish' => implode(' ', $progress['blockers'])]);
        }

        $r->update(['is_active' => true, 'published_at' => $r->published_at ?? now()]);
        PurgeSiteCache::dispatch($r->id)->afterCommit();
        $host = Str::after($r->siteUrl(), '://');

        return redirect('/pedidos/sala')->with('success', 'O seu menu está publicado em '.rtrim($host, '/').'.');
    }

    public function unpublish(Request $request): RedirectResponse
    {
        $r = $this->restaurant();
        $request->validate(['confirm' => ['required', 'in:sim']], ['confirm.*' => 'Confirme que quer tirar o site do ar.']);
        $r->update(['is_active' => false]);
        PurgeSiteCache::dispatch($r->id)->afterCommit();

        return back()->with('success', 'O site saiu do ar. Pode voltar a publicar quando quiser.');
    }

    /** Passo opcional dos pagamentos: por agora, o cliente paga ao empregado. */
    public function payAtWaiter(): RedirectResponse
    {
        $r = $this->restaurant();
        $r->update(['pay_at_waiter_chosen_at' => now()]);

        return back()->with('success', 'Combinado: por agora, o cliente paga ao empregado. Pode ligar os pagamentos quando quiser.');
    }
}
