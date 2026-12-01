<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Models\Table;
use App\Support\CurrentRestaurant;
use App\Support\QrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Mesas e QR: criar mesas, ativar/desativar, invalidar QR e imprimir os cartões. */
class TablesController extends Controller
{
    public function __construct(private CurrentRestaurant $current) {}

    private function restaurant(): Restaurant
    {
        $restaurant = $this->current->get();
        abort_unless(in_array($this->current->role()?->value, ['owner', 'manager'], true), 403, 'Só o dono ou o gerente gerem as mesas.');

        return $restaurant;
    }

    private function tableOf(Restaurant $restaurant, Table $table): Table
    {
        abort_unless($table->restaurant_id === $restaurant->id, 404);

        return $table;
    }

    public function index(): Response
    {
        $r = $this->restaurant();
        $open = $r->tables()->whereHas('sessions', fn ($q) => $q->whereNull('closed_at'))->pluck('id')->flip();

        return Inertia::render('tables/Index', [
            'service' => $r->service_mode->value,
            'tables' => $r->tables()->get()->map(fn (Table $t) => [
                'id' => $t->id,
                'label' => $t->label,
                'is_active' => $t->is_active,
                'in_use' => $open->has($t->id),
                'qr_url' => $t->qrUrl(),
                'qr' => QrCode::dataUri($t->qrUrl(), 320),
            ])->values(),
        ]);
    }

    /** Uma mesa ("12") ou várias de uma vez ("1-20"). */
    public function store(Request $request): RedirectResponse
    {
        $r = $this->restaurant();
        $data = $request->validate(
            ['labels' => ['required', 'string', 'max:40', 'regex:/^\s*([A-Za-z0-9]{1,8}|\d{1,3}\s*-\s*\d{1,3})\s*$/']],
            ['labels.regex' => 'Escreva o nome de uma mesa (ex.: 12 ou E1) ou um intervalo (ex.: 1-20).'],
        );

        $labels = preg_match('/^\s*(\d{1,3})\s*-\s*(\d{1,3})\s*$/', $data['labels'], $m)
            ? array_map('strval', range(min($m[1], $m[2]), max($m[1], $m[2])))
            : [trim($data['labels'])];

        if (count($labels) > 100) {
            return back()->withErrors(['labels' => 'Crie no máximo 100 mesas de cada vez.']);
        }

        $created = 0;
        foreach ($labels as $label) {
            $created += $r->tables()->firstOrCreate(['label' => $label])->wasRecentlyCreated ? 1 : 0;
        }

        return back()->with('success', match (true) {
            $created === 0 => 'Essas mesas já existiam.',
            $created === 1 => 'Mesa criada.',
            default => "{$created} mesas criadas.",
        });
    }

    public function update(Request $request, Table $table): RedirectResponse
    {
        $r = $this->restaurant();
        $table = $this->tableOf($r, $table);
        $data = $request->validate([
            'label' => ['sometimes', 'string', 'max:8', 'regex:/^[A-Za-z0-9-]+$/', Rule::unique('tables', 'label')->where('restaurant_id', $r->id)->ignore($table->id)],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'label.unique' => 'Já existe uma mesa com esse nome.',
            'label.regex' => 'Use só letras, números e hífen (ex.: 12 ou E1).',
        ]);

        // Mudar o nome muda o endereço do QR: o cartão antigo deixa de funcionar.
        if (isset($data['label']) && $data['label'] !== $table->label) {
            $table->token_version++;
        }
        $table->update($data);

        return back()->with('success', isset($data['is_active'])
            ? ($data['is_active'] ? "Mesa {$table->label} ativa." : "Mesa {$table->label} desativada: o QR deixa de aceitar pedidos.")
            : "Mesa renomeada para {$table->label}. Imprima o cartão novo.");
    }

    public function rotate(Table $table): RedirectResponse
    {
        $table = $this->tableOf($this->restaurant(), $table);
        $table->rotateToken();

        return back()->with('success', "QR da mesa {$table->label} trocado. O cartão antigo deixou de funcionar: imprima o novo.");
    }

    /** Página para imprimir os cartões de mesa (A4, 6 por folha). */
    public function print(Request $request): Response
    {
        $r = $this->restaurant();
        $ids = array_filter(array_map('intval', explode(',', (string) $request->query('mesas', ''))));
        $tables = $r->tables()->where('is_active', true)->when($ids, fn ($q) => $q->whereIn('id', $ids))->get();
        if ($r->qr_printed_at === null) {
            $r->update(['qr_printed_at' => now()]); // primeiros passos: cartões abertos para imprimir
        }

        return Inertia::render('tables/Print', [
            'venue' => ['name' => $r->name, 'primary' => $r->brand_primary, 'accent' => $r->brand_accent],
            'cards' => $tables->map(fn (Table $t) => ['id' => $t->id, 'label' => $t->label, 'qr' => QrCode::dataUri($t->qrUrl(), 440)])->values(),
        ]);
    }
}
