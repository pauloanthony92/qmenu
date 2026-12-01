<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** Dar ou tirar o papel de super admin. É a única forma de criar um super admin. */
class ManageSuperAdmin extends Command
{
    protected $signature = 'qmenu:admin {email} {--remover : Tira o papel de super admin}';

    protected $description = 'Dá (ou tira, com --remover) o acesso de super admin a uma conta';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('Não existe nenhuma conta com esse email.');

            return self::FAILURE;
        }

        $grant = ! $this->option('remover');
        $user->forceFill(['is_super_admin' => $grant])->save();
        $this->info($grant
            ? "{$user->email} é agora super admin. Na primeira entrada em /admin configura o código do telemóvel."
            : "{$user->email} deixou de ser super admin.");

        return self::SUCCESS;
    }
}
