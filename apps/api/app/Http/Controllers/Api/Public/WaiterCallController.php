<?php

namespace App\Http\Controllers\Api\Public;

use App\Events\WaiterCalled;
use App\Http\Controllers\Controller;
use App\Models\Table;
use App\Models\WaiterCall;
use App\Support\TableToken;
use App\Support\TenantResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** "Chamar empregado" no menu à mesa. Só com o QR válido; uma chamada por mesa de 2 em 2 minutos. */
class WaiterCallController extends Controller
{
    public function __construct(private TenantResolver $resolver) {}

    public function store(Request $request, string $host, string $label): JsonResponse
    {
        $restaurant = $this->resolver->resolve($host);
        $table = $restaurant ? Table::where('restaurant_id', $restaurant->id)->where('label', $label)->first() : null;
        if (! $table || ! TableToken::valid($table, (string) $request->input('token'))) {
            return response()->json(['message' => 'Este QR já não é válido.'], 404);
        }

        $recent = WaiterCall::where('table_id', $table->id)
            ->whereNull('answered_at')
            ->where('created_at', '>=', now()->subMinutes(WaiterCall::COOLDOWN_MINUTES))
            ->exists();
        if ($recent) {
            return response()->json(['ok' => true, 'already' => true]);
        }

        $call = WaiterCall::create(['restaurant_id' => $restaurant->id, 'table_id' => $table->id]);
        WaiterCalled::dispatch($call->load('table'));

        return response()->json(['ok' => true, 'already' => false], 201);
    }
}
