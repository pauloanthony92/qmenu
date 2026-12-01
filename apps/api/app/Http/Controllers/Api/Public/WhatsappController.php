<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Models\Table;
use App\Models\WhatsappContact;
use App\Support\PhoneNumber;
use App\Support\TableToken;
use App\Support\TenantResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Consentimento para promoções por WhatsApp, dado pelo cliente que leu o QR da mesa.
 * Guarda o texto exato que o cliente aceitou. Só funciona com um QR válido e com o pedido ligado no restaurante.
 */
class WhatsappController extends Controller
{
    public function __construct(private TenantResolver $resolver) {}

    public static function consentText(string $restaurant, string $locale): string
    {
        return $locale === 'en'
            ? "I agree to receive promotions from {$restaurant} on WhatsApp. I can cancel at any time."
            : "Aceito receber promoções de {$restaurant} por WhatsApp. Pode cancelar quando quiser.";
    }

    public function store(Request $request, string $host): JsonResponse
    {
        $restaurant = $this->resolver->resolve($host);
        if (! $restaurant) {
            return response()->json(['message' => 'Não existe nenhum restaurante ativo neste endereço.'], 404);
        }

        $data = $request->validate([
            'table' => ['required', 'array'],
            'table.label' => ['required', 'string', 'max:8'],
            'table.token' => ['required', 'string', 'max:64'],
            'country' => ['required', 'string', 'max:6'],
            'number' => ['required', 'string', 'max:30'],
            'consent' => ['accepted'],
            'locale' => ['nullable', 'in:pt,en'],
        ], [
            'consent.accepted' => 'Tem de aceitar para receber promoções.',
            'number.required' => 'Indique um número de telemóvel válido.',
            'country.required' => 'Indique o indicativo do país.',
        ]);

        $table = Table::where('restaurant_id', $restaurant->id)->where('label', $data['table']['label'])->first();
        if (! $table || ! TableToken::valid($table, $data['table']['token'])) {
            return response()->json(['message' => 'Este QR já não é válido.'], 404);
        }
        if (! $restaurant->whatsapp_optin) {
            return response()->json(['message' => 'Este restaurante não está a pedir o WhatsApp.'], 409);
        }

        $phone = PhoneNumber::e164($data['country'], $data['number']);
        if (! $phone) {
            throw ValidationException::withMessages(['number' => 'Indique um número de telemóvel válido.']);
        }

        $locale = $data['locale'] ?? 'pt';
        WhatsappContact::updateOrCreate(
            ['restaurant_id' => $restaurant->id, 'phone' => $phone],
            [
                'consent_text' => self::consentText($restaurant->name, $locale),
                'consented_at' => now(),
                'unsubscribed_at' => null,
                'table_label' => $table->label,
                'locale' => $locale,
            ],
        );

        return response()->json(['ok' => true], 201);
    }
}
