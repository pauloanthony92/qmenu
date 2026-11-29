<?php

use App\Http\Controllers\Panel\LiveOrdersController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome');
})->name('home');

// Depois de entrar, o painel abre nos pedidos ao vivo.
Route::redirect('dashboard', '/pedidos/sala')->middleware(['auth', 'verified'])->name('dashboard');

// Painel do restaurante
Route::middleware(['auth', 'verified', 'restaurant'])->prefix('pedidos')->name('orders.')->group(function () {
    Route::redirect('/', '/pedidos/sala');
    Route::get('sala', [LiveOrdersController::class, 'floor'])->name('floor');
    Route::get('cozinha', [LiveOrdersController::class, 'kitchen'])->name('kitchen');
    Route::post('{order}/estado', [LiveOrdersController::class, 'move'])->name('move');
    Route::post('contas/{session}/fechar', [LiveOrdersController::class, 'closeTable'])->name('close-table');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
