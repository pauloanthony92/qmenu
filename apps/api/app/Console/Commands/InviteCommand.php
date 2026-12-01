<?php

namespace App\Console\Commands;

use App\Admin\Invitations;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/** Envia um convite e mostra o link (para ensaios ou quando o email falha). */
class InviteCommand extends Command
{
    protected $signature = 'qmenu:convite {email}';

    protected $description = 'Envia um convite para criar conta e mostra o link';

    public function handle(): int
    {
        try {
            $inv = Invitations::send(User::where('is_super_admin', true)->orderBy('id')->first(), (string) $this->argument('email'));
        } catch (ValidationException $e) {
            $this->error(collect($e->errors())->flatten()->first());

            return self::FAILURE;
        }

        $this->info('Convite enviado para '.$inv->email.'.');
        $this->line(Invitations::link($inv->plain_token));

        return self::SUCCESS;
    }
}
