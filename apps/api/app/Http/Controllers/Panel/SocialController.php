<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Support\CurrentRestaurant;
use App\Support\SocialLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Redes e avaliações: redes sociais, link do Google Maps e pedido de WhatsApp aos clientes. */
class SocialController extends Controller
{
    public function __construct(private CurrentRestaurant $current) {}

    private function restaurant(): Restaurant
    {
        $restaurant = $this->current->get();
        abort_unless(in_array($this->current->role()?->value, ['owner', 'manager'], true), 403, 'Só o dono ou o gerente mudam as redes.');

        return $restaurant;
    }

    public function edit(): Response
    {
        $r = $this->restaurant();

        return Inertia::render('restaurant/Social', [
            'social' => [
                'instagram' => $r->instagram,
                'facebook' => $r->facebook,
                'tiktok' => $r->tiktok,
                'google_maps_url' => $r->google_maps_url,
                'whatsapp_optin' => (bool) $r->whatsapp_optin,
            ],
            'contacts' => $r->whatsappContacts()->whereNull('unsubscribed_at')->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $r = $this->restaurant();
        $data = $request->validate([
            'instagram' => ['nullable', 'string', 'max:200'],
            'facebook' => ['nullable', 'string', 'max:200'],
            'tiktok' => ['nullable', 'string', 'max:200'],
            'google_maps_url' => ['nullable', 'string', 'max:500'],
            'whatsapp_optin' => ['boolean'],
        ]);

        $values = [];
        $errors = [];
        foreach (['instagram', 'facebook', 'tiktok'] as $network) {
            try {
                $values[$network] = SocialLinks::handle($network, $data[$network] ?? null);
            } catch (InvalidArgumentException) {
                $errors[$network] = 'Indique o nome de utilizador ou o link do perfil.';
            }
        }
        try {
            $values['google_maps_url'] = SocialLinks::googleMapsUrl($data['google_maps_url'] ?? null);
        } catch (InvalidArgumentException) {
            $errors['google_maps_url'] = 'Indique um link do Google Maps.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $r->update($values + ['whatsapp_optin' => (bool) ($data['whatsapp_optin'] ?? false)]);
        $r->bumpMenuVersion(); // o site mostra logo as alterações

        return back()->with('success', 'Redes e avaliações guardadas.');
    }
}
