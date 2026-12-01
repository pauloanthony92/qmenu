<?php

namespace App\Http\Controllers\Api\Public;

use App\Actions\PlaceOrder;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Public\OrderResource;
use App\Models\Order;
use App\Models\Table;
use App\Models\TableSession;
use App\Support\TableToken;
use App\Support\TenantResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private TenantResolver $resolver) {}

    /** O QR desta mesa é válido? Usado pelo Astro antes de mostrar o menu com pedidos. */
    public function table(Request $request, string $host, string $label): JsonResponse
    {
        $restaurant = $this->resolver->resolve($host);
        $table = $restaurant ? Table::where('restaurant_id', $restaurant->id)->where('label', $label)->first() : null;

        if (! $table || ! TableToken::valid($table, $request->query('t'))) {
            return response()->json(['message' => 'Este QR já não é válido.'], 404);
        }

        $session = $table->sessions()->whereNull('closed_at')->latest('id')->first();

        return response()->json(['label' => $table->label, 'session_id' => $session?->public_id]);
    }

    public function store(Request $request, string $host, PlaceOrder $placeOrder): JsonResponse
    {
        $restaurant = $this->resolver->resolve($host);
        if (! $restaurant) {
            return response()->json(['message' => 'Não existe nenhum restaurante ativo neste endereço.'], 404);
        }
        if ($restaurant->offline_at !== null) {
            return response()->json(['message' => 'Este menu já não está disponível.'], 410);
        }

        $data = $request->validate([
            'table' => ['nullable', 'array'],
            'table.label' => ['required_with:table', 'string', 'max:8'],
            'table.token' => ['required_with:table', 'string', 'max:64'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.dish_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'items.*.option_ids' => ['sometimes', 'array', 'max:10'],
            'items.*.option_ids.*' => ['integer'],
            'items.*.note' => ['nullable', 'string', 'max:140'],
            'locale' => ['sometimes', 'string', 'in:pt,en'],
        ], [
            'items.required' => 'O pedido está vazio.',
            'items.*.quantity.max' => 'Pode pedir até 20 unidades de cada prato.',
            'items.*.note.max' => 'A nota pode ter até 140 caracteres.',
        ]);

        $order = $placeOrder->handle($restaurant, $data);

        return (new OrderResource($order->load('items', 'table', 'session')))->response()->setStatusCode(201);
    }

    public function show(Order $order): OrderResource
    {
        return new OrderResource($order->load('items', 'table', 'session'));
    }

    /** Conta da mesa: todos os pedidos enviados por quem está sentado à mesa. */
    public function session(TableSession $session): JsonResponse
    {
        $orders = $session->orders()->with('items', 'table', 'session')->get();
        $valid = $orders->where('status', '!=', OrderStatus::Cancelled);

        return response()->json([
            'id' => $session->public_id,
            'table' => $session->table->label,
            'open' => $session->closed_at === null,
            'total_cents' => $valid->sum('total_cents'),
            'orders' => OrderResource::collection($orders)->resolve(),
        ]);
    }
}
