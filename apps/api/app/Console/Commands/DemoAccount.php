<?php

namespace App\Console\Commands;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Conta demo@qmenu.pt, dona só da Taberna do Largo, para mostrar a QMenu sem usar a conta de admin. */
class DemoAccount extends Command
{
    protected $signature = 'qmenu:conta-demo';

    protected $description = 'Cria (ou repõe a palavra-passe de) demo@qmenu.pt, com acesso só à Taberna do Largo';

    public function handle(): int
    {
        $taberna = Restaurant::where('slug', 'taberna')->first();
        if (! $taberna) {
            $this->error('Ainda não existe a Taberna do Largo. Corra primeiro qmenu:demo-restaurante.');

            return self::FAILURE;
        }

        $password = Str::password(14, symbols: false);
        DB::transaction(function () use ($taberna, $password) {
            $user = User::firstOrNew(['email' => 'demo@qmenu.pt']);
            $user->forceFill(['name' => 'Demonstração QMenu', 'password' => Hash::make($password), 'email_verified_at' => now(), 'is_super_admin' => false])->save();
            $user->restaurants()->sync([$taberna->id => ['role' => 'owner']]);
        });

        $this->info('Conta de demonstração pronta (só vê a Taberna do Largo).');
        $this->line('Entrar: '.rtrim((string) config('app.url'), '/').'/login');
        $this->line('Email: demo@qmenu.pt');
        $this->line('Palavra-passe: '.$password);

        return self::SUCCESS;
    }
}
