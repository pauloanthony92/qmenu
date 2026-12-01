<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminLog;
use App\Admin\AdminState;
use App\Billing\BillingStatus;
use App\Http\Controllers\Controller;
use App\Models\AdminAction;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/** Área do super admin: resumo, lista, ficha e registo de ações. */
class RestaurantsController extends Controller
{
    /** O mesmo estado que AdminState::for, em SQL (para filtrar e contar na base de dados). */
    private const STATE_SQL = "CASE
        WHEN restaurants.billing_exempt THEN 'exempt'
        WHEN restaurants.admin_offline_at IS NOT NULL THEN 'admin_offline'
        WHEN restaurants.admin_suspended_at IS NOT NULL THEN 'admin_suspended'
        WHEN restaurants.offline_at IS NOT NULL THEN 'offline'
        WHEN restaurants.suspended_at IS NOT NULL THEN 'suspended'
        WHEN restaurants.subscription_status = 'past_due' THEN 'past_due'
        WHEN restaurants.subscription_status IN ('active', 'canceled') THEN 'active'
        ELSE 'trial' END";

    public function dashboard(): Response
    {
        $byState = Restaurant::query()->selectRaw(self::STATE_SQL.' as state, count(*) as n')->groupBy('state')->pluck('n', 'state');
        $counts = collect(array_keys(AdminState::LABELS))->mapWithKeys(fn ($s) => [$s => (int) ($byState[$s] ?? 0)])->all();
        $paying = $counts['active'] + $counts['past_due'];

        return Inertia::render('admin/Dashboard', [
            'dashboard' => [
                'total' => array_sum($counts),
                'by_state' => $counts,
                'labels' => AdminState::LABELS,
                'new_this_week' => Restaurant::where('created_at', '>=', now()->subDays(7))->count(),
                'published' => Restaurant::where('is_active', true)->count(),
                'unpublished' => Restaurant::where('is_active', false)->count(),
                'mrr_cents' => $paying * (int) config('qmenu.billing.price_cents'),
                'new_demo_requests' => \App\Models\DemoRequest::where('status', 'novo')->count(),
            ],
        ]);
    }

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'state' => ['nullable', 'in:'.implode(',', array_keys(AdminState::LABELS))],
            'published' => ['nullable', 'in:0,1'],
        ]);
        $q = trim((string) ($filters['q'] ?? ''));

        $restaurants = Restaurant::query()
            ->select('restaurants.*')
            ->selectRaw(self::STATE_SQL.' as admin_state')
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('name', 'like', "%{$q}%")
                ->orWhere('slug', 'like', '%'.str_replace(' ', '-', mb_strtolower($q)).'%')
                ->orWhere('nif', $q)))
            ->when($filters['state'] ?? null, fn (Builder $b, $s) => $b->whereRaw(self::STATE_SQL.' = ?', [$s]))
            ->when(isset($filters['published']), fn (Builder $b) => $b->where('is_active', $filters['published'] === '1'))
            ->with(['users' => fn ($u) => $u->wherePivot('role', 'owner')->orderBy('users.id')])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(50)->withQueryString()
            ->through(fn (Restaurant $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'slug' => $r->slug,
                'owner' => ($o = $r->users->first()) ? ['name' => $o->name, 'email' => $o->email] : null,
                'created_at' => $r->created_at->toIso8601String(),
                'published' => (bool) $r->is_active,
                'state' => $r->admin_state,
                'state_label' => AdminState::LABELS[$r->admin_state],
            ]);

        return Inertia::render('admin/Restaurants', [
            'restaurants' => $restaurants,
            'filters' => ['q' => $q, 'state' => $filters['state'] ?? '', 'published' => $filters['published'] ?? ''],
            'labels' => AdminState::LABELS,
        ]);
    }

    public function show(Restaurant $restaurant): Response
    {
        $r = $restaurant->load(['users' => fn ($u) => $u->orderBy('users.id')]);
        $state = AdminState::for($r);
        $url = fn (?string $path) => $path ? Storage::disk('public')->url($path) : null;

        return Inertia::render('admin/Restaurant', [
            'restaurant' => [
                'id' => $r->id,
                'name' => $r->name,
                'slug' => $r->slug,
                'site_url' => $r->siteUrl(),
                'logo_url' => $url($r->logo_path),
                'service' => $r->service_mode->value,
                'address' => $r->address,
                'phone' => $r->phone,
                'nif' => $r->nif,
                'created_at' => $r->created_at->toIso8601String(),
                'published' => (bool) $r->is_active,
                'published_at' => $r->published_at?->toIso8601String(),
                'state' => $state,
                'state_label' => AdminState::LABELS[$state],
                'billing' => [
                    'legal_name' => $r->legal_name,
                    'address' => trim(implode(', ', array_filter([$r->billing_address, trim($r->billing_postcode.' '.$r->billing_city)]))),
                    'region' => $r->billing_region,
                    'trial_ends_at' => $r->trial_ends_at?->toIso8601String(),
                    'paid_until' => $r->paid_until?->toIso8601String(),
                    'subscription_status' => $r->subscription_status,
                    'has_subscription' => $r->stripe_subscription_id !== null,
                    'suspended_at' => $r->suspended_at?->toIso8601String(),
                    'offline_at' => $r->offline_at?->toIso8601String(),
                    'exempt' => (bool) $r->billing_exempt,
                    'trial_days_left' => BillingStatus::trialDaysLeft($r),
                ],
                'admin' => [
                    'suspended_at' => $r->admin_suspended_at?->toIso8601String(),
                    'suspended_reason' => $r->admin_suspended_reason,
                    'offline_at' => $r->admin_offline_at?->toIso8601String(),
                    'offline_reason' => $r->admin_offline_reason,
                ],
                'team' => $r->users->map(fn (User $u) => [
                    'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->pivot->role,
                    'blocked' => $u->isBlocked(), 'blocked_reason' => $u->blocked_reason, 'super_admin' => (bool) $u->is_super_admin,
                ])->values(),
                'no_owner_with_access' => ! $r->users->contains(fn (User $u) => $u->pivot->role === 'owner' && ! $u->isBlocked()),
                'invoices' => $r->subscriptionInvoices()->latest('id')->limit(24)->get()->map(fn ($i) => [
                    'id' => $i->id, 'period' => $i->period_start->locale('pt_PT')->translatedFormat('F Y'), 'status' => $i->status,
                    'number' => $i->number, 'url' => $i->url, 'error' => $i->error, 'total_cents' => $i->net_cents + $i->vat_cents,
                ])->values(),
                'actions' => AdminAction::with('admin', 'user')->where('restaurant_id', $r->id)->latest('id')->limit(50)->get()->map(fn ($a) => $this->action($a))->values(),
            ],
            'can' => ['extend_trial' => $r->stripe_subscription_id === null],
        ]);
    }

    public function log(Request $request): Response
    {
        $action = $request->validate(['action' => ['nullable', 'in:'.implode(',', array_keys(AdminLog::LABELS))]])['action'] ?? null;

        return Inertia::render('admin/Log', [
            'actions' => AdminAction::with('admin', 'restaurant', 'user')
                ->when($action, fn ($q) => $q->where('action', $action))
                ->latest('id')->paginate(50)->withQueryString()
                ->through(fn ($a) => $this->action($a)),
            'filters' => ['action' => $action ?? ''],
            'labels' => AdminLog::LABELS,
        ]);
    }

    private function action(AdminAction $a): array
    {
        return [
            'id' => $a->id,
            'action' => $a->action,
            'label' => AdminLog::LABELS[$a->action] ?? $a->action,
            'reason' => $a->reason,
            'data' => $a->data,
            'admin' => $a->admin?->name,
            'restaurant' => $a->relationLoaded('restaurant') && $a->restaurant ? ['id' => $a->restaurant->id, 'name' => $a->restaurant->name] : null,
            'user' => $a->user ? ['id' => $a->user->id, 'name' => $a->user->name, 'email' => $a->user->email] : null,
            'created_at' => $a->created_at->toIso8601String(),
        ];
    }
}
