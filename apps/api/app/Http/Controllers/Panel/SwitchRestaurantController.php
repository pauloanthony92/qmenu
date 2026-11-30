<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Support\CurrentRestaurant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Trocar o restaurante em que se trabalha no painel (só entre os da própria equipa). */
class SwitchRestaurantController extends Controller
{
    public function __invoke(Request $request, CurrentRestaurant $current, int $restaurant): RedirectResponse
    {
        $target = $request->user()->restaurants()->whereKey($restaurant)->firstOrFail();
        $current->switchTo($target);

        return redirect('/pedidos/sala')->with('success', "A trabalhar em {$target->name}.");
    }
}
