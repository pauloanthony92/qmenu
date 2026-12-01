<?php

namespace App\Http\Middleware;

use App\Support\CurrentRestaurant;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Páginas do painel do restaurante: exigem que a pessoa pertença à equipa de um restaurante. */
class EnsureRestaurantMember
{
    public function __construct(private CurrentRestaurant $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->current->get()) {
            return Inertia::render('restaurant/NoRestaurant')->toResponse($request)->setStatusCode(403);
        }
        // Mensalidade suspensa: o painel só mostra a página para regularizar.
        if (! $this->current->get()->acceptsOrders() && ! $request->is('mensalidade', 'mensalidade/*', 'restaurante/*', 'pedidos', 'pedidos/*')) {
            return redirect('/mensalidade');
        }

        return $next($request);
    }
}
