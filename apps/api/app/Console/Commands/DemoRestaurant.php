<?php

namespace App\Console\Commands;

use App\Jobs\PurgeSiteCache;
use App\Models\User;
use Database\Seeders\DemoRestaurantsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Cria (ou repõe) a Taberna do Largo, com menu, fotos e 12 mesas, e dá-a a uma conta.
 * Funciona em produção: não depende de pagamentos simulados e o restaurante fica isento de mensalidade.
 * Correr de novo repõe o menu de demonstração (as alterações ao menu perdem-se).
 */
class DemoRestaurant extends Command
{
    protected $signature = 'qmenu:demo-restaurante {email : Conta que fica dona do restaurante}';

    protected $description = 'Cria o restaurante de demonstração (Taberna do Largo) e dá-o a uma conta';

    public function handle(): int
    {
        $owner = User::where('email', mb_strtolower(trim((string) $this->argument('email'))))->first();
        if (! $owner) {
            $this->error('Não existe nenhuma conta com esse email.');

            return self::FAILURE;
        }

        $r = DB::transaction(function () use ($owner) {
            $r = (new DemoRestaurantsSeeder)->taberna();
            $r->update(['ordering_enabled' => true, 'confirm_orders' => true]); // mostra Sala → Balcão → Cozinha
            $owner->restaurants()->syncWithoutDetaching([$r->id => ['role' => 'owner']]);

            return $r;
        });

        try {
            PurgeSiteCache::dispatchSync($r->id);
        } catch (Throwable) {
            $this->warn('Não foi possível limpar a cache do site (o serviço web está ligado?).');
        }

        $this->info("{$r->name} pronta, na conta {$owner->email}.");
        $this->line('Site: '.$r->siteUrl());
        $this->line('Mesa 7: '.$r->tables()->where('label', '7')->first()?->qrUrl());

        return self::SUCCESS;
    }
}
