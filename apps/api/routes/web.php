<?php

use App\Http\Controllers\Panel\LiveOrdersController;
use App\Http\Controllers\Panel\MenuController;
use App\Http\Controllers\Panel\PaymentSettingsController;
use App\Http\Controllers\Panel\SwitchRestaurantController;
use App\Http\Controllers\Panel\TablesController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// A raiz leva ao painel (ou ao login, para quem ainda não entrou).
Route::redirect('/', '/pedidos/sala')->name('home');

// Depois de entrar, o painel abre nos pedidos ao vivo.
Route::redirect('dashboard', '/pedidos/sala')->middleware(['auth', 'verified'])->name('dashboard');

// Painel do restaurante
Route::post('restaurante/{restaurant}', SwitchRestaurantController::class)
    ->middleware(['auth', 'verified'])->whereNumber('restaurant')->name('panel.switch-restaurant');

Route::middleware(['auth', 'verified', 'restaurant'])->prefix('pedidos')->name('orders.')->group(function () {
    Route::redirect('/', '/pedidos/sala');
    Route::get('sala', [LiveOrdersController::class, 'floor'])->name('floor');
    Route::get('cozinha', [LiveOrdersController::class, 'kitchen'])->name('kitchen');
    Route::post('{order}/estado', [LiveOrdersController::class, 'move'])->name('move');
    Route::post('contas/{session}/fechar', [LiveOrdersController::class, 'closeTable'])->name('close-table');
});

Route::middleware(['auth', 'verified', 'restaurant'])->prefix('menu')->name('menu.')->group(function () {
    Route::get('/', [MenuController::class, 'index'])->name('index');
    Route::post('pratos', [MenuController::class, 'store'])->name('dishes.store');
    Route::put('pratos/{dish}', [MenuController::class, 'update'])->name('dishes.update');
    Route::post('pratos/{dish}/esgotado', [MenuController::class, 'soldOut'])->name('dishes.sold-out');
    Route::post('pratos/{dish}/foto', [MenuController::class, 'photo'])->name('dishes.photo');
    Route::delete('pratos/{dish}/foto', [MenuController::class, 'deletePhoto'])->name('dishes.photo.delete');
});

Route::middleware(['auth', 'verified', 'restaurant'])->prefix('mesas')->name('tables.')->group(function () {
    Route::get('/', [TablesController::class, 'index'])->name('index');
    Route::get('imprimir', [TablesController::class, 'print'])->name('print');
    Route::post('/', [TablesController::class, 'store'])->name('store');
    Route::patch('{table}', [TablesController::class, 'update'])->name('update');
    Route::post('{table}/trocar-qr', [TablesController::class, 'rotate'])->name('rotate');
});

Route::middleware(['auth', 'verified', 'restaurant'])->prefix('pagamentos')->name('settings.payments')->group(function () {
    Route::get('/', [PaymentSettingsController::class, 'show']);
    Route::match(['get', 'post'], 'stripe', [PaymentSettingsController::class, 'connectStripe'])->name('.stripe');
    Route::get('stripe/regresso', [PaymentSettingsController::class, 'stripeReturn'])->name('.stripe-return');
    Route::put('faturacao', [PaymentSettingsController::class, 'updateInvoicing'])->name('.invoicing');
    Route::put('regras', [PaymentSettingsController::class, 'updateRules'])->name('.rules');
    Route::post('faturas/{payment}/repetir', [PaymentSettingsController::class, 'retryInvoice'])->name('.retry');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
