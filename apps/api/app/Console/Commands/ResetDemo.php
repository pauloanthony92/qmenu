<?php

namespace App\Console\Commands;

use App\Jobs\PurgeSiteCache;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\TableSession;
use App\Models\User;
use Database\Seeders\DemoRestaurantsSeeder;
use Database\Seeders\DemoStateSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Prepara uma apresentação: Taberna do Largo e Pastelaria Aurora sempre no mesmo estado, sem tocar noutras contas. */
class ResetDemo extends Command
{
    protected $signature = 'qmenu:demo';

    protected $description = 'Repõe os restaurantes de demonstração (Taberna do Largo e Pastelaria Aurora)';

    private const SLUGS = ['taberna', 'aurora'];

    public function handle(): int
    {
        if (config('qmenu.payments') !== 'fake' || config('qmenu.invoicing') !== 'fake') {
            $this->error('O modo de demonstração só corre com pagamentos e faturas simulados.');

            return self::FAILURE;
        }

        // 1. Apagar a atividade dos restaurantes de demo (só esses).
        $ids = Restaurant::whereIn('slug', self::SLUGS)->pluck('id');
        Payment::whereIn('restaurant_id', $ids)->delete();
        Order::whereIn('restaurant_id', $ids)->delete();
        \App\Models\Reservation::whereIn('restaurant_id', $ids)->delete();
        TableSession::whereIn('restaurant_id', $ids)->delete();
        \App\Models\WaiterCall::whereIn('restaurant_id', $ids)->delete(); // chamadas de ensaios anteriores

        // 2. Restaurantes, menus e horário de apresentação.
        $seeder = new DemoRestaurantsSeeder;
        $seeder->allDay = true;
        $seeder->run();

        $taberna = Restaurant::where('slug', 'taberna')->firstOrFail();
        $aurora = Restaurant::where('slug', 'aurora')->firstOrFail();
        $taberna->tables()->whereNotIn('label', array_map('strval', range(1, 12)))->delete();
        $taberna->tables()->update(['is_active' => true]);
        $taberna->update(['ordering_enabled' => true, 'confirm_orders' => false]); // os pedidos de exemplo vão direto à cozinha
        $aurora->update(['ordering_enabled' => true]);

        // 3. Contas de demonstração.
        $demo = $this->user('demo@qmenu.pt', 'Demonstração QMenu');
        $demo->restaurants()->syncWithoutDetaching([$taberna->id => ['role' => 'owner'], $aurora->id => ['role' => 'owner']]);
        $kitchen = $this->user('cozinha@qmenu.pt', 'Cozinha da Taberna');
        $kitchen->restaurants()->syncWithoutDetaching([$taberna->id => ['role' => 'kitchen']]);

        // 4. Estado inicial da apresentação.
        try {
            (new DemoStateSeeder)->setContainer($this->laravel)->__invoke();
        } catch (ValidationException $e) {
            $this->error('Não foi possível preparar o estado da demonstração: '.implode(' ', $e->validator->errors()->all()));

            return self::FAILURE;
        }

        // A demo mostra o fluxo Sala → Balcão → Cozinha (os pedidos de exemplo já estão na cozinha).
        $taberna->update(['confirm_orders' => true]);

        // 5. O site público mostra logo o menu novo.
        foreach ([$taberna, $aurora] as $r) {
            try {
                PurgeSiteCache::dispatchSync($r->id);
            } catch (Throwable) {
                $this->warn("Não foi possível limpar a cache do site de {$r->name} (o Astro está ligado?).");
            }
        }

        $this->info('Demonstração pronta.');
        $this->line('Dia de serviço: '.now($taberna->timezone)->toDateString().' (a Cozinha só mostra os pedidos deste dia: corra de novo no dia da apresentação)');
        $this->line('Painel: '.rtrim(config('app.url'), '/').'/login (demo@qmenu.pt / qmenu-demo)');
        $this->line('Cozinha: cozinha@qmenu.pt / qmenu-demo');
        $this->line('Mesa 7: '.$taberna->tables()->where('label', '7')->first()->qrUrl());
        $this->line('Mesa 12: '.$taberna->tables()->where('label', '12')->first()->qrUrl());
        $this->line('Aurora: '.$aurora->siteUrl());

        return self::SUCCESS;
    }

    private function user(string $email, string $name): User
    {
        $user = User::firstOrNew(['email' => $email]);
        $user->forceFill(['name' => $name, 'password' => Hash::make('qmenu-demo'), 'email_verified_at' => now()])->save();

        return $user;
    }
}
