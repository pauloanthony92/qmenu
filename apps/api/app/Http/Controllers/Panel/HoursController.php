<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Support\CurrentRestaurant;
use App\Support\HoursRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

/** Horário de abertura do restaurante. */
class HoursController extends Controller
{
    public function __construct(private CurrentRestaurant $current) {}

    private function restaurant(): Restaurant
    {
        $restaurant = $this->current->get();
        abort_unless(in_array($this->current->role()?->value, ['owner', 'manager'], true), 403, 'Só o dono ou o gerente mudam o horário.');

        return $restaurant;
    }

    public function edit(): Response
    {
        $restaurant = $this->restaurant();

        return Inertia::render('settings/Hours', [
            'hours' => $restaurant->openingHours()->orderBy('weekday')->orderBy('opens')->get()
                ->map(fn ($p) => ['weekday' => $p->weekday, 'opens' => substr($p->opens, 0, 5), 'closes' => substr($p->closes, 0, 5)])->values(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $restaurant = $this->restaurant();
        $validator = Validator::make($request->all(), HoursRules::rules(), HoursRules::messages());
        $validator->after(fn ($v) => HoursRules::after($v));
        $hours = $validator->validate()['hours'];

        DB::transaction(function () use ($restaurant, $hours) {
            $restaurant->openingHours()->delete();
            foreach ($hours as $p) {
                $restaurant->openingHours()->create(['weekday' => $p['weekday'], 'opens' => $p['opens'], 'closes' => $p['closes']]);
            }
            $restaurant->bumpMenuVersion(); // o site mostra "aberto até…"
        });

        return back()->with('success', 'Horário guardado.');
    }
}
