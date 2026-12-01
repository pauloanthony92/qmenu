<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Models\WhatsappContact;
use App\Support\CurrentRestaurant;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Clientes que aceitaram promoções por WhatsApp. O restaurante envia-as pelo seu WhatsApp Business. */
class WhatsappContactsController extends Controller
{
    public function __construct(private CurrentRestaurant $current) {}

    private function restaurant(): Restaurant
    {
        $restaurant = $this->current->get();
        abort_unless(in_array($this->current->role()?->value, ['owner', 'manager'], true), 403, 'Só o dono ou o gerente veem os clientes WhatsApp.');

        return $restaurant;
    }

    private function find(int $id): WhatsappContact
    {
        return $this->restaurant()->whatsappContacts()->findOrFail($id);
    }

    public function index(): Response
    {
        $r = $this->restaurant();
        $contacts = $r->whatsappContacts()->latest('consented_at')->latest('id')->limit(2000)->get();

        return Inertia::render('restaurant/WhatsappContacts', [
            'optin' => (bool) $r->whatsapp_optin,
            'counts' => [
                'active' => $r->whatsappContacts()->whereNull('unsubscribed_at')->count(),
                'unsubscribed' => $r->whatsappContacts()->whereNotNull('unsubscribed_at')->count(),
            ],
            'contacts' => $contacts->map(fn (WhatsappContact $c) => [
                'id' => $c->id,
                'phone' => $c->phone,
                'consented_at' => $c->consented_at->toIso8601String(),
                'table' => $c->table_label,
                'unsubscribed' => (bool) $c->unsubscribed_at,
            ])->values(),
        ]);
    }

    public function export(): StreamedResponse
    {
        $r = $this->restaurant();
        $name = 'clientes-whatsapp-'.$r->slug.'-'.now($r->timezone)->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($r) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}"); // o Excel abre os acentos certos
            fwrite($out, "numero,aceitou_em,mesa,idioma\n");
            $r->whatsappContacts()->whereNull('unsubscribed_at')->orderBy('consented_at')->each(function (WhatsappContact $c) use ($out, $r) {
                fputcsv($out, [$c->phone, $c->consented_at->setTimezone($r->timezone)->format('Y-m-d H:i'), $c->table_label, $c->locale], ',', '"', '');
            });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function unsubscribe(int $contact): RedirectResponse
    {
        $c = $this->find($contact);
        $c->update(['unsubscribed_at' => now()]);

        return back()->with('success', "{$c->phone} já não recebe promoções.");
    }

    public function destroy(int $contact): RedirectResponse
    {
        $c = $this->find($contact);
        $c->delete();

        return back()->with('success', "{$c->phone} foi apagado.");
    }
}
