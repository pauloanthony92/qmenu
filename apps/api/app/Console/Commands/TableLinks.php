<?php

namespace App\Console\Commands;

use App\Models\Restaurant;
use Illuminate\Console\Command;

/** Lista os endereços dos QR das mesas de um restaurante (para testar ou imprimir). */
class TableLinks extends Command
{
    protected $signature = 'qmenu:mesas {slug : Slug do restaurante, ex.: taberna} {--rodar= : Rodar o token desta mesa}';

    protected $description = 'Mostra os endereços dos QR das mesas de um restaurante';

    public function handle(): int
    {
        $restaurant = Restaurant::where('slug', $this->argument('slug'))->first();
        if (! $restaurant) {
            $this->error('Não existe nenhum restaurante com esse slug.');

            return self::FAILURE;
        }

        if ($label = $this->option('rodar')) {
            $table = $restaurant->tables()->where('label', $label)->first();
            if (! $table) {
                $this->error("A mesa {$label} não existe.");

                return self::FAILURE;
            }
            $table->rotateToken();
            $this->info("Token da mesa {$label} rodado. O QR antigo deixou de funcionar.");
        }

        $this->table(['Mesa', 'Endereço do QR'], $restaurant->tables()->get()->map(fn ($t) => [$t->label, $t->qrUrl()]));

        return self::SUCCESS;
    }
}
