<?php

namespace App\Http\Controllers\Api\Public;

use App\Events\ReservationChanged;
use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\Restaurant;
use App\Support\PhoneNumber;
use App\Support\Slots;
use App\Support\TenantResolver;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Reservas de mesa e horas para levantar encomendas, pedidas pelo site do restaurante. */
class ReservationController extends Controller
{
    public function __construct(private TenantResolver $resolver, private Slots $slots) {}

    /** Horas livres: ?date=AAAA-MM-DD para reservas, sem data para levantar hoje. */
    public function slots(Request $request, string $host): JsonResponse
    {
        $restaurant = $this->restaurant($host);
        $date = (string) $request->query('date', '');

        return response()->json($date !== ''
            ? ['date' => $date, 'slots' => $restaurant->reservations_enabled ? $this->slots->reservation($restaurant, $date) : []]
            : ['slots' => $restaurant->takeaway_enabled ? $this->slots->pickup($restaurant) : []]);
    }

    public function store(Request $request, string $host): JsonResponse
    {
        $restaurant = $this->restaurant($host);
        if (! $restaurant->reservations_enabled || ! $restaurant->acceptsOrders()) {
            throw ValidationException::withMessages(['reservation' => 'Este restaurante não está a aceitar reservas pela internet. Ligue para o restaurante.']);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email:rfc', 'max:120'],
            'party_size' => ['required', 'integer', 'min:1', 'max:'.$restaurant->reservation_max_party],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:300'],
            'locale' => ['sometimes', 'string', 'in:pt,en'],
        ], [
            'name.required' => 'Escreva o seu nome.',
            'name.min' => 'Escreva o seu nome.',
            'phone.required' => 'Escreva o seu telemóvel.',
            'email.email' => 'Escreva um email completo, por exemplo nome@exemplo.pt.',
            'party_size.required' => 'Diga quantas pessoas são.',
            'party_size.max' => "Pela internet, reserva até {$restaurant->reservation_max_party} pessoas. Para grupos maiores, ligue para o restaurante.",
            'party_size.min' => 'Diga quantas pessoas são.',
            'date.required' => 'Escolha o dia.',
            'date.date_format' => 'Escolha o dia.',
            'time.required' => 'Escolha a hora.',
            'time.date_format' => 'Escolha a hora.',
            'note.max' => 'A nota pode ter até 300 caracteres.',
        ]);

        $phone = PhoneNumber::e164('351', $data['phone']);
        if (! $phone) {
            throw ValidationException::withMessages(['phone' => 'Escreva um número de telemóvel válido, para o restaurante o poder contactar.']);
        }

        $at = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$data['date']} {$data['time']}", $restaurant->timezone ?: 'Europe/Lisbon');
        if (! $at || ! $this->slots->contains($this->slots->reservation($restaurant, $data['date']), $at)) {
            throw ValidationException::withMessages(['time' => 'Esta hora já não está disponível. Escolha outra.']);
        }

        // O mesmo telemóvel não pede duas reservas para a mesma hora (duplo toque, recarregar a página).
        $existing = Reservation::where('restaurant_id', $restaurant->id)
            ->where('phone', $phone)
            ->where('starts_at', $at->utc())
            ->whereIn('status', ['pending', 'confirmed'])
            ->first();
        if ($existing) {
            return response()->json($this->present($existing), 200);
        }

        $reservation = Reservation::create([
            'restaurant_id' => $restaurant->id,
            'name' => trim($data['name']),
            'phone' => $phone,
            'email' => $data['email'] ?? null,
            'party_size' => $data['party_size'],
            'starts_at' => $at,
            'note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
            'locale' => $data['locale'] ?? 'pt',
            'status' => 'pending',
        ]);
        ReservationChanged::dispatch($reservation);

        return response()->json($this->present($reservation), 201);
    }

    public function show(Reservation $reservation): JsonResponse
    {
        return response()->json($this->present($reservation));
    }

    /** O cliente cancela (pedida ou já confirmada), até à hora da reserva. */
    public function cancel(Reservation $reservation): JsonResponse
    {
        if (in_array($reservation->status, ['pending', 'confirmed'], true) && $reservation->starts_at->isFuture()) {
            $reservation->update(['status' => 'cancelled', 'decided_at' => now()]);
            ReservationChanged::dispatch($reservation);
        }

        return response()->json($this->present($reservation->fresh()));
    }

    private function restaurant(string $host): Restaurant
    {
        $restaurant = $this->resolver->resolve($host);
        abort_if(! $restaurant || $restaurant->isOffline(), 404, 'Não existe nenhum restaurante ativo neste endereço.');

        return $restaurant;
    }

    private function present(Reservation $r): array
    {
        $tz = $r->restaurant->timezone ?: 'Europe/Lisbon';

        return [
            'id' => $r->public_id,
            'status' => $r->status,
            'name' => $r->name,
            'party_size' => $r->party_size,
            'starts_at' => $r->starts_at->setTimezone($tz)->toIso8601String(),
            'date' => $r->starts_at->setTimezone($tz)->toDateString(),
            'time' => $r->starts_at->setTimezone($tz)->format('H:i'),
            'note' => $r->note,
            'decline_reason' => $r->decline_reason,
            'can_cancel' => in_array($r->status, ['pending', 'confirmed'], true) && $r->starts_at->isFuture(),
            'restaurant' => ['name' => $r->restaurant->name, 'phone' => $r->restaurant->phone],
        ];
    }
}
