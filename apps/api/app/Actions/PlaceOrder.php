<?php

namespace App\Actions;

use App\Enums\OrderStatus;
use App\Enums\ServiceMode;
use App\Events\OrderPlaced;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\Table;
use App\Support\OpeningStatus;
use App\Support\PhoneNumber;
use App\Support\Slots;
use App\Support\TableToken;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cria um pedido a partir do carrinho do cliente.
 * Os preços são sempre recalculados aqui: o browser só envia pratos, quantidades e opções.
 */
class PlaceOrder
{
    public function __construct(private OpeningStatus $hours, private Slots $slots) {}

    /**
     * @param  array{table?: array{label: string, token: string}|null, items: array<int, array{dish_id: int, quantity: int, option_ids?: int[], note?: string|null}>, locale?: string}  $input
     */
    public function handle(Restaurant $restaurant, array $input): Order
    {
        if (! empty($input['pickup'])) {
            return $this->takeaway($restaurant, $input);
        }

        if (! $restaurant->ordering_enabled || ! $restaurant->acceptsOrders() || ! $this->hours->for($restaurant->loadMissing('openingHours'))['is_open']) {
            throw ValidationException::withMessages(['ordering' => 'Os pedidos estão fechados neste momento.']);
        }

        $table = $this->table($restaurant, $input['table'] ?? null);
        $lines = $this->lines($restaurant, $input['items']);

        $locale = $input['locale'] ?? 'pt';
        $locale = in_array($locale, $restaurant->locales, true) ? $locale : 'pt';

        return DB::transaction(function () use ($restaurant, $table, $lines, $locale) {
            // Bloqueia o restaurante para numerar os pedidos do dia sem repetir números.
            Restaurant::whereKey($restaurant->id)->lockForUpdate()->first();
            $today = now($restaurant->timezone)->toDateString();
            $number = (int) Order::where('restaurant_id', $restaurant->id)->whereDate('service_date', $today)->max('number') + 1;

            $order = Order::create([
                'restaurant_id' => $restaurant->id,
                'table_id' => $table?->id,
                'table_session_id' => $table?->openSession()->id,
                'service_date' => $today,
                'number' => $number,
                'status' => $restaurant->confirm_orders ? OrderStatus::Pending : OrderStatus::Received,
                'locale' => $locale,
                'total_cents' => array_sum(array_column($lines, 'line_total_cents')),
                'placed_at' => now(),
                'status_changed_at' => now(),
            ]);
            $order->items()->createMany($lines);

            OrderPlaced::dispatch($order);

            return $order;
        });
    }

    /** Encomenda para levantar: sem mesa, com nome, telemóvel e hora. Pode ser feita antes de abrir. */
    private function takeaway(Restaurant $restaurant, array $input): Order
    {
        if (! $restaurant->takeaway_enabled || ! $restaurant->acceptsOrders()) {
            throw ValidationException::withMessages(['ordering' => 'Este restaurante não está a aceitar encomendas.']);
        }

        $pickup = $input['pickup'];
        $phone = PhoneNumber::e164('351', (string) ($pickup['phone'] ?? ''));
        if (! $phone) {
            throw ValidationException::withMessages(['pickup.phone' => 'Escreva um número de telemóvel válido, para o restaurante o poder contactar.']);
        }
        try {
            $at = CarbonImmutable::parse((string) ($pickup['at'] ?? ''));
        } catch (\Throwable) {
            $at = null;
        }
        if (! $at || ! $this->slots->contains($this->slots->pickup($restaurant), $at)) {
            throw ValidationException::withMessages(['pickup.at' => 'Esta hora já não está disponível. Escolha outra.']);
        }

        $lines = $this->lines($restaurant, $input['items']);
        $locale = in_array($input['locale'] ?? 'pt', $restaurant->locales, true) ? ($input['locale'] ?? 'pt') : 'pt';
        $online = $restaurant->takeawayPaysOnline();

        return DB::transaction(function () use ($restaurant, $lines, $locale, $pickup, $phone, $at, $online) {
            Restaurant::whereKey($restaurant->id)->lockForUpdate()->first();
            $day = $at->setTimezone($restaurant->timezone)->toDateString();
            $number = (int) Order::where('restaurant_id', $restaurant->id)->whereDate('service_date', $day)->max('number') + 1;

            $order = Order::create([
                'restaurant_id' => $restaurant->id,
                'kind' => 'takeaway',
                'customer_name' => trim((string) $pickup['name']),
                'customer_phone' => $phone,
                'pickup_at' => $at,
                'pay_online' => $online,
                'service_date' => $day,
                'number' => $number,
                'status' => $online ? OrderStatus::AwaitingPayment : ($restaurant->confirm_orders ? OrderStatus::Pending : OrderStatus::Received),
                'locale' => $locale,
                'total_cents' => array_sum(array_column($lines, 'line_total_cents')),
                'placed_at' => now(),
                'status_changed_at' => now(),
            ]);
            $order->items()->createMany($lines);

            // Com pagamento online, a cozinha só a vê depois de paga.
            if (! $online) {
                OrderPlaced::dispatch($order);
            }

            return $order;
        });
    }

    private function table(Restaurant $restaurant, ?array $input): ?Table
    {
        if ($restaurant->service_mode !== ServiceMode::Mesa) {
            return null;
        }

        $table = $input
            ? Table::where('restaurant_id', $restaurant->id)->where('label', $input['label'] ?? '')->first()
            : null;

        if (! $table || ! TableToken::valid($table, $input['token'] ?? null)) {
            throw ValidationException::withMessages(['table' => 'Este QR já não é válido. Peça ajuda ao empregado ou leia o QR da mesa outra vez.']);
        }

        return $table;
    }

    /** @return array<int, array<string, mixed>> */
    private function lines(Restaurant $restaurant, array $items): array
    {
        $dishes = Dish::with('optionGroups.options')
            ->where('restaurant_id', $restaurant->id)
            ->whereIn('id', array_column($items, 'dish_id'))
            ->get()
            ->keyBy('id');

        $errors = [];
        $lines = [];

        foreach ($items as $i => $item) {
            $dish = $dishes->get($item['dish_id']);

            if (! $dish || ! $dish->is_visible) {
                $errors["items.$i.dish_id"] = 'Este prato já não está no menu.';

                continue;
            }
            if ($dish->sold_out) {
                $errors["items.$i.dish_id"] = "{$dish->name['pt']} acabou de esgotar.";

                continue;
            }

            $chosen = collect($item['option_ids'] ?? [])->unique();
            $options = [];
            $extra = 0;

            foreach ($dish->optionGroups as $group) {
                $picked = $group->options->whereIn('id', $chosen);

                if ($picked->count() > 1) {
                    $errors["items.$i.option_ids"] = 'Escolha só uma opção em '.$group->name['pt'].'.';
                } elseif ($group->required && $picked->isEmpty()) {
                    $errors["items.$i.option_ids"] = 'Escolha uma opção em '.$group->name['pt'].'.';
                } elseif ($option = $picked->first()) {
                    $options[] = ['group' => $group->name, 'option' => $option->name, 'extra_cents' => $option->extra_cents];
                    $extra += $option->extra_cents;
                }
            }

            $known = $dish->optionGroups->flatMap->options->pluck('id');
            if ($chosen->diff($known)->isNotEmpty()) {
                $errors["items.$i.option_ids"] = 'Uma das opções escolhidas não existe neste prato.';
            }

            $unit = $dish->price_cents + $extra;
            $lines[] = [
                'dish_id' => $dish->id,
                'name' => $dish->name,
                'quantity' => $item['quantity'],
                'unit_price_cents' => $unit,
                'options' => $options,
                'note' => filled($item['note'] ?? null) ? trim($item['note']) : null,
                'line_total_cents' => $unit * $item['quantity'],
            ];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $lines;
    }
}
