<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tarefas da casa (correr `php artisan schedule:work` em desenvolvimento).
Schedule::command('qmenu:expirar-pagamentos')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('qmenu:fechar-contas')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('qmenu:mensalidades')->hourly()->withoutOverlapping();
