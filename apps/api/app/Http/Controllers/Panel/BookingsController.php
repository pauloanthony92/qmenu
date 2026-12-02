<?php

namespace App\Http\Controllers\Panel;

use App\Enums\OrderStatus;
use App\Events\ReservationChanged;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\Restaurant;
use App\Support\CurrentRestaurant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Encomendas para levantar e reservas de mesa: listas do dia e as regras de cada uma. */
class BookingsController extends Controller
{
    public function __construct(private CurrentRestaurant $current) {}

    public function takeaway(): Response
    {
        $r = $this->current->get();
        $tz = $r->timezone ?: 'Europe/Lisbon';
        $today = now($tz)->toDateString();

        $orders = Order::with('items')
            ->where('restaurant_id', $r->id)
            ->where('kind', 'takeaway')
            ->whereDate('service_date', '>=', $today)
            ->where('status', '!=', OrderStatus::AwaitingPayment)
            ->orderBy('pickup_at')
            ->get();

        return Inertia::render('bookings/Takeaway', [
            'settings' => [
                'enabled' => (bool) $r->takeaway_enabled,
                'payment' => $r->takeaway_payment,
                'lead_minutes' => (int) $r->takeaway_lead_minutes,
                'online_available' => $r->stripe_charges_enabled || config('qmenu.payments') === 'fake',
                'link' => rtrim($r->siteUrl(), '/').'/encomendar',
            ],
            'can_edit' => $this->canEdit(),
            'orders' => $orders->map(fn (Order $o) => [
                'id' => $o->public_id,
                'number' => $o->number,
                'status' => $o->status->value,
                'pickup_date' => $o->pickup_at?->setTimezone($tz)->toDateString(),
                'pickup_time' => $o->pickup_at?->setTimezone($tz)->format('H:i'),
                'name' => $o->customer_name,
                'phone' => $o->customer_phone,
                'total_cents' => $o->total_cents,
                'paid' => $o->pay_online,
                'items' => $o->items->map(fn ($i) => [
                    'quantity' => $i->quantity,
                    'name' => $i->name['pt'],
                    'options' => array_map(fn ($opt) => $opt['option']['pt'], $i->options),
                    'note' => $i->note,
                ])->values(),
            ])->values(),
        ]);
    }

    public function updateTakeaway(Request $request): RedirectResponse
    {
        $r = $this->editable();
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'payment' => ['required', Rule::in(['pickup', 'online'])],
            'lead_minutes' => ['required', 'integer', 'min:5', 'max:240'],
        ], [
            'lead_minutes.min' => 'O tempo de preparação é de pelo menos 5 minutos.',
            'lead_minutes.max' => 'O tempo de preparação é no máximo 4 horas (240 minutos).',
        ]);
        if ($data['payment'] === 'online' && ! $r->stripe_charges_enabled && config('qmenu.payments') !== 'fake') {
            return back()->withErrors(['payment' => 'Para pedir o pagamento online, ligue primeiro o Stripe em Pagamentos e faturação.']);
        }

        $r->update([
            'takeaway_enabled' => $data['enabled'],
            'takeaway_payment' => $data['payment'],
            'takeaway_lead_minutes' => $data['lead_minutes'],
        ]);

        return back()->with('success', $data['enabled'] ? 'Encomendas ligadas.' : 'Encomendas desligadas.');
    }

    public function reservations(): Response
    {
        $r = $this->current->get();
        $tz = $r->timezone ?: 'Europe/Lisbon';

        $list = Reservation::where('restaurant_id', $r->id)
            ->where(fn ($q) => $q
                ->where('starts_at', '>=', now()->subHours(3))
                ->orWhere(fn ($q) => $q->where('status', 'pending')))
            ->orderBy('starts_at')
            ->limit(300)
            ->get();

        return Inertia::render('bookings/Reservations', [
            'settings' => [
                'enabled' => (bool) $r->reservations_enabled,
                'max_party' => (int) $r->reservation_max_party,
                'link' => rtrim($r->siteUrl(), '/').'/reservar',
            ],
            'can_edit' => $this->canEdit(),
            'reservations' => $list->map(fn (Reservation $x) => [
                'id' => $x->public_id,
                'status' => $x->status,
                'name' => $x->name,
                'phone' => $x->phone,
                'email' => $x->email,
                'party_size' => $x->party_size,
                'date' => $x->starts_at->setTimezone($tz)->toDateString(),
                'time' => $x->starts_at->setTimezone($tz)->format('H:i'),
                'past' => $x->starts_at->isPast(),
                'note' => $x->note,
                'decline_reason' => $x->decline_reason,
                'created_at' => $x->created_at->toIso8601String(),
            ])->values(),
        ]);
    }

    public function updateReservations(Request $request): RedirectResponse
    {
        $r = $this->editable();
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'max_party' => ['required', 'integer', 'min:1', 'max:50'],
        ], [
            'max_party.min' => 'Aceite pelo menos 1 pessoa por reserva.',
            'max_party.max' => 'O máximo por reserva é 50 pessoas.',
        ]);

        $r->update(['reservations_enabled' => $data['enabled'], 'reservation_max_party' => $data['max_party']]);

        return back()->with('success', $data['enabled'] ? 'Reservas ligadas.' : 'Reservas desligadas.');
    }

    public function accept(Reservation $reservation): RedirectResponse
    {
        $this->own($reservation);
        if ($reservation->status !== 'pending') {
            return back()->with('error', 'Esta reserva já foi respondida. A lista foi atualizada.');
        }
        $reservation->update(['status' => 'confirmed', 'decided_at' => now()]);
        ReservationChanged::dispatch($reservation);

        return back()->with('success', "Reserva de {$reservation->name} aceite.");
    }

    public function decline(Request $request, Reservation $reservation): RedirectResponse
    {
        $this->own($reservation);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']], ['reason.max' => 'O motivo pode ter até 200 caracteres.']);
        if (! in_array($reservation->status, ['pending', 'confirmed'], true)) {
            return back()->with('error', 'Esta reserva já foi cancelada. A lista foi atualizada.');
        }
        $reservation->update(['status' => 'declined', 'decline_reason' => $data['reason'] ?? null, 'decided_at' => now()]);
        ReservationChanged::dispatch($reservation);

        return back()->with('success', "Reserva de {$reservation->name} recusada.");
    }

    private function own(Reservation $reservation): void
    {
        abort_unless($reservation->restaurant_id === $this->current->get()->id, 404);
        abort_if($this->current->role()?->value === 'kitchen', 403, 'A cozinha não responde a reservas.');
    }

    private function canEdit(): bool
    {
        return in_array($this->current->role()?->value, ['owner', 'manager'], true);
    }

    private function editable(): Restaurant
    {
        abort_unless($this->canEdit(), 403, 'Só o dono ou o gerente mudam estas regras.');

        return $this->current->get();
    }
}
