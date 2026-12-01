<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminLog;
use App\Admin\Invitations;
use App\Http\Controllers\Controller;
use App\Models\DemoRequest;
use App\Models\Invitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Pedidos de apresentação feitos em qmenu.pt. */
class DemoRequestsController extends Controller
{
    public function index(Request $request): Response
    {
        $filter = in_array($request->query('estado'), DemoRequest::STATUSES, true) ? $request->query('estado') : null;

        $requests = DemoRequest::query()
            ->when($filter, fn ($q) => $q->where('status', $filter))
            ->latest()->latest('id')->limit(300)->get();
        $invites = Invitation::whereIn('demo_request_id', $requests->pluck('id'))->latest('id')->get()->unique('demo_request_id')->keyBy('demo_request_id');

        return Inertia::render('admin/DemoRequests', [
            'filter' => $filter,
            'statuses' => DemoRequest::STATUS_LABELS,
            'counts' => collect(DemoRequest::STATUSES)->mapWithKeys(fn ($s) => [$s => 0])
                ->merge(DemoRequest::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)),
            'requests' => $requests->map(fn (DemoRequest $d) => [
                'id' => $d->id,
                'name' => $d->name,
                'restaurant' => $d->restaurant,
                'email' => $d->email,
                'phone' => $d->phone,
                'city' => $d->city,
                'tables' => $d->tablesLabel(),
                'message' => $d->message,
                'status' => $d->status,
                'invitation' => ($i = $invites->get($d->id)) ? $i->state() : null,
                'created_at' => $d->created_at->toIso8601String(),
            ])->values(),
        ]);
    }

    public function status(Request $request, DemoRequest $demoRequest): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(DemoRequest::STATUSES)]], [
            'status.required' => 'Escolha um estado.',
            'status.in' => 'Escolha um estado.',
        ])['status'];

        DB::transaction(function () use ($request, $demoRequest, $status) {
            $demoRequest->update(['status' => $status]);
            AdminLog::record($request->user(), 'demo.status', data: ['email' => $demoRequest->email, 'status' => $status]);
        });

        return back()->with('success', "{$demoRequest->restaurant}: ".DemoRequest::STATUS_LABELS[$status].'.');
    }

    public function invite(Request $request, DemoRequest $demoRequest): RedirectResponse
    {
        try {
            $inv = Invitations::send($request->user(), $demoRequest->email, $demoRequest);
        } catch (ValidationException $e) {
            // Nesta página não há campo de email: a mensagem aparece como aviso.
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', "Convite enviado para {$inv->email}.");
    }
}
