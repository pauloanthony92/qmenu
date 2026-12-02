<?php

use App\Http\Controllers\Onboarding\RegisterRestaurantController;
use App\Http\Controllers\Panel\AppearanceController;
use App\Http\Controllers\Panel\HoursController;
use App\Http\Controllers\Panel\LiveOrdersController;
use App\Http\Controllers\Panel\MenuController;
use App\Http\Controllers\Panel\OnboardingController;
use App\Http\Controllers\Panel\PaymentSettingsController;
use App\Http\Controllers\Panel\SubscriptionController;
use App\Http\Controllers\Panel\SwitchRestaurantController;
use App\Http\Controllers\Panel\TablesController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// A raiz leva ao painel (ou ao login, para quem ainda não entrou).
Route::redirect('/', '/pedidos/sala')->name('home');

// Depois de entrar, o painel abre nos pedidos ao vivo.
Route::redirect('dashboard', '/pedidos/sala')->middleware(['auth'])->name('dashboard');

// Registo: passo 1 é a conta (/register); passos 2 e 3 aqui.
Route::redirect('registo', '/register');
Route::middleware('auth')->prefix('registo')->group(function () {
    Route::get('restaurante', [RegisterRestaurantController::class, 'create'])->name('onboarding.restaurant');
    Route::get('endereco', [RegisterRestaurantController::class, 'checkAddress'])->name('onboarding.address');
    Route::post('restaurante', [RegisterRestaurantController::class, 'store'])->name('onboarding.restaurant.store');
});

// Painel do restaurante
Route::middleware(['auth', 'restaurant'])->group(function () {
    Route::get('horario', [HoursController::class, 'edit'])->name('hours.edit');
    Route::put('horario', [HoursController::class, 'update'])->name('hours.update');
    Route::get('primeiros-passos', [OnboardingController::class, 'show'])->name('onboarding.first-steps');
    Route::get('mensalidade', [SubscriptionController::class, 'show'])->name('subscription.show');
    Route::put('mensalidade/dados', [SubscriptionController::class, 'updateDetails'])->name('subscription.details');
    Route::post('mensalidade/cartao', [SubscriptionController::class, 'addCard'])->name('subscription.card');
    Route::post('mensalidade/gerir', [SubscriptionController::class, 'manage'])->name('subscription.manage');
    Route::get('mensalidade/voltar', [SubscriptionController::class, 'return'])->name('subscription.return');
    Route::post('publicar', [OnboardingController::class, 'publish'])->name('onboarding.publish');
    Route::post('despublicar', [OnboardingController::class, 'unpublish'])->name('onboarding.unpublish');
    Route::post('pagamentos/empregado', [OnboardingController::class, 'payAtWaiter'])->name('onboarding.pay-at-waiter');
    Route::get('redes', [\App\Http\Controllers\Panel\SocialController::class, 'edit'])->name('social.edit');
    Route::put('redes', [\App\Http\Controllers\Panel\SocialController::class, 'update'])->name('social.update');
    Route::get('clientes-whatsapp', [\App\Http\Controllers\Panel\WhatsappContactsController::class, 'index'])->name('whatsapp.index');
    Route::get('clientes-whatsapp/exportar', [\App\Http\Controllers\Panel\WhatsappContactsController::class, 'export'])->name('whatsapp.export');
    Route::post('clientes-whatsapp/{contact}/cancelou', [\App\Http\Controllers\Panel\WhatsappContactsController::class, 'unsubscribe'])->whereNumber('contact')->name('whatsapp.unsubscribe');
    Route::delete('clientes-whatsapp/{contact}', [\App\Http\Controllers\Panel\WhatsappContactsController::class, 'destroy'])->whereNumber('contact')->name('whatsapp.destroy');
    Route::get('aparencia', [AppearanceController::class, 'edit'])->name('appearance.edit');
    Route::put('aparencia', [AppearanceController::class, 'update'])->name('appearance.update');
    Route::post('aparencia/logotipo', [AppearanceController::class, 'logo'])->name('appearance.logo');
    Route::post('aparencia/capa', [AppearanceController::class, 'cover'])->name('appearance.cover');
});
Route::post('restaurante/{restaurant}', SwitchRestaurantController::class)
    ->middleware(['auth'])->whereNumber('restaurant')->name('panel.switch-restaurant');

Route::middleware(['auth', 'restaurant'])->prefix('pedidos')->name('orders.')->group(function () {
    Route::redirect('/', '/pedidos/sala');
    Route::get('sala', [LiveOrdersController::class, 'floor'])->name('floor');
    Route::get('cozinha', [LiveOrdersController::class, 'kitchen'])->name('kitchen');
    Route::get('balcao', [LiveOrdersController::class, 'counter'])->name('counter');
    Route::post('balcao/confirmar', [LiveOrdersController::class, 'toggleConfirmation'])->name('counter.toggle');
    Route::post('{order}/aceitar', [LiveOrdersController::class, 'accept'])->name('accept');
    Route::post('{order}/recusar', [LiveOrdersController::class, 'reject'])->name('reject');
    Route::post('{order}/estado', [LiveOrdersController::class, 'move'])->name('move');
    Route::post('contas/{session}/fechar', [LiveOrdersController::class, 'closeTable'])->name('close-table');
    Route::post('contas/{session}/pago-fora', [LiveOrdersController::class, 'payOutside'])->name('pay-outside');
    Route::post('pagamentos/{payment}/recebido', [LiveOrdersController::class, 'outsideReceived'])->name('outside-received');
    Route::post('pagamentos/{payment}/nao-recebido', [LiveOrdersController::class, 'outsideNotReceived'])->name('outside-not-received');
    Route::post('chamadas/{call}/atendido', [LiveOrdersController::class, 'answerCall'])->whereNumber('call')->name('answer-call');
});

Route::middleware(['auth', 'restaurant'])->group(function () {
    Route::get('encomendas', [\App\Http\Controllers\Panel\BookingsController::class, 'takeaway'])->name('takeaway.index');
    Route::put('encomendas', [\App\Http\Controllers\Panel\BookingsController::class, 'updateTakeaway'])->name('takeaway.update');
    Route::get('reservas', [\App\Http\Controllers\Panel\BookingsController::class, 'reservations'])->name('reservations.index');
    Route::put('reservas', [\App\Http\Controllers\Panel\BookingsController::class, 'updateReservations'])->name('reservations.update');
    Route::post('reservas/{reservation}/aceitar', [\App\Http\Controllers\Panel\BookingsController::class, 'accept'])->name('reservations.accept');
    Route::post('reservas/{reservation}/recusar', [\App\Http\Controllers\Panel\BookingsController::class, 'decline'])->name('reservations.decline');
});

Route::middleware(['auth', 'restaurant'])->prefix('menu')->name('menu.')->group(function () {
    Route::get('/', [MenuController::class, 'index'])->name('index');
    Route::post('pratos', [MenuController::class, 'store'])->name('dishes.store');
    Route::post('categorias', [MenuController::class, 'storeCategory'])->name('categories.store');
    Route::post('categorias/ordem', [MenuController::class, 'reorderCategories'])->name('categories.reorder');
    Route::put('categorias/{category}', [MenuController::class, 'updateCategory'])->name('categories.update');
    Route::delete('categorias/{category}', [MenuController::class, 'destroyCategory'])->name('categories.destroy');
    Route::put('pratos/{dish}', [MenuController::class, 'update'])->name('dishes.update');
    Route::delete('pratos/{dish}', [MenuController::class, 'destroy'])->name('dishes.destroy');
    Route::post('pratos/{dish}/esgotado', [MenuController::class, 'soldOut'])->name('dishes.sold-out');
    Route::post('pratos/{dish}/foto', [MenuController::class, 'photo'])->name('dishes.photo');
    Route::delete('pratos/{dish}/foto', [MenuController::class, 'deletePhoto'])->name('dishes.photo.delete');
});

Route::middleware(['auth', 'restaurant'])->prefix('mesas')->name('tables.')->group(function () {
    Route::get('/', [TablesController::class, 'index'])->name('index');
    Route::get('imprimir', [TablesController::class, 'print'])->name('print');
    Route::post('/', [TablesController::class, 'store'])->name('store');
    Route::patch('{table}', [TablesController::class, 'update'])->name('update');
    Route::post('{table}/trocar-qr', [TablesController::class, 'rotate'])->name('rotate');
});

Route::middleware(['auth', 'restaurant'])->prefix('pagamentos')->name('settings.payments')->group(function () {
    Route::get('/', [PaymentSettingsController::class, 'show']);
    Route::match(['get', 'post'], 'stripe', [PaymentSettingsController::class, 'connectStripe'])->name('.stripe');
    Route::get('stripe/regresso', [PaymentSettingsController::class, 'stripeReturn'])->name('.stripe-return');
    Route::put('faturacao', [PaymentSettingsController::class, 'updateInvoicing'])->name('.invoicing');
    Route::put('regras', [PaymentSettingsController::class, 'updateRules'])->name('.rules');
    Route::post('faturas/{payment}/repetir', [PaymentSettingsController::class, 'retryInvoice'])->name('.retry');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

// Área do super admin da QMenu: 404 para todos os outros; depois do código do telemóvel nesta sessão.
Route::middleware('super-admin:2fa')->prefix('admin/2fa')->group(function () {
    Route::get('configurar', [\App\Http\Controllers\Admin\TwoFactorController::class, 'setup'])->name('admin.2fa.setup');
    Route::post('configurar', [\App\Http\Controllers\Admin\TwoFactorController::class, 'confirm'])->middleware('throttle:6,1');
    Route::get('/', [\App\Http\Controllers\Admin\TwoFactorController::class, 'challenge'])->name('admin.2fa');
    Route::post('/', [\App\Http\Controllers\Admin\TwoFactorController::class, 'verify'])->middleware('throttle:6,1');
});
Route::middleware('super-admin')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\RestaurantsController::class, 'dashboard'])->name('dashboard');
    Route::get('restaurantes', [\App\Http\Controllers\Admin\RestaurantsController::class, 'index'])->name('restaurants');
    Route::get('restaurantes/{restaurant}', [\App\Http\Controllers\Admin\RestaurantsController::class, 'show'])->name('restaurant');
    Route::get('registo', [\App\Http\Controllers\Admin\RestaurantsController::class, 'log'])->name('log');
    Route::get('equipa', [\App\Http\Controllers\Admin\TeamController::class, 'index'])->name('team');
    Route::get('pedidos', [\App\Http\Controllers\Admin\DemoRequestsController::class, 'index'])->name('demo-requests');
    Route::post('pedidos/{demoRequest}/estado', [\App\Http\Controllers\Admin\DemoRequestsController::class, 'status'])->name('demo-requests.status');
    Route::post('pedidos/{demoRequest}/convidar', [\App\Http\Controllers\Admin\DemoRequestsController::class, 'invite'])->name('demo-requests.invite');
    Route::get('convites', [\App\Http\Controllers\Admin\InvitationsController::class, 'index'])->name('invitations');
    Route::post('convites', [\App\Http\Controllers\Admin\InvitationsController::class, 'store'])->name('invitations.store');
    Route::post('convites/{invitation}/reenviar', [\App\Http\Controllers\Admin\InvitationsController::class, 'resend'])->name('invitations.resend');
    Route::post('convites/{invitation}/cancelar', [\App\Http\Controllers\Admin\InvitationsController::class, 'cancel'])->name('invitations.cancel');
    Route::post('equipa', [\App\Http\Controllers\Admin\TeamController::class, 'grant'])->name('team.grant');
    Route::post('equipa/{user}/remover', [\App\Http\Controllers\Admin\TeamController::class, 'revoke'])->name('team.revoke');
    Route::post('restaurantes/{restaurant}/suspender', [\App\Http\Controllers\Admin\ActionsController::class, 'suspend'])->name('restaurant.suspend');
    Route::post('restaurantes/{restaurant}/reativar', [\App\Http\Controllers\Admin\ActionsController::class, 'reactivate'])->name('restaurant.reactivate');
    Route::post('restaurantes/{restaurant}/tirar-do-ar', [\App\Http\Controllers\Admin\ActionsController::class, 'offline'])->name('restaurant.offline');
    Route::post('restaurantes/{restaurant}/repor-no-ar', [\App\Http\Controllers\Admin\ActionsController::class, 'online'])->name('restaurant.online');
    Route::post('restaurantes/{restaurant}/dias-gratis', [\App\Http\Controllers\Admin\ActionsController::class, 'extendTrial'])->name('restaurant.extend-trial');
    Route::post('restaurantes/{restaurant}/isentar', [\App\Http\Controllers\Admin\ActionsController::class, 'exempt'])->name('restaurant.exempt');
    Route::post('restaurantes/{restaurant}/retirar-isencao', [\App\Http\Controllers\Admin\ActionsController::class, 'unexempt'])->name('restaurant.unexempt');
    Route::post('faturas/{invoice}/emitida', [\App\Http\Controllers\Admin\ActionsController::class, 'invoiceIssued'])->name('invoice.issued');
    Route::post('pessoas/{user}/bloquear', [\App\Http\Controllers\Admin\ActionsController::class, 'block'])->name('user.block');
    Route::post('pessoas/{user}/desbloquear', [\App\Http\Controllers\Admin\ActionsController::class, 'unblock'])->name('user.unblock');
});
