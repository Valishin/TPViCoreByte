<?php

use App\Http\Controllers\Api\DiagnosticsController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\NetworkController;
use App\Http\Controllers\Pos\AboutController;
use App\Http\Controllers\Pos\AuthController;
use App\Http\Controllers\Pos\BillingCustomerController;
use App\Http\Controllers\Pos\CashController;
use App\Http\Controllers\Pos\CatalogController;
use App\Http\Controllers\Pos\CheckoutController;
use App\Http\Controllers\Pos\CourierController;
use App\Http\Controllers\Pos\CustomerController;
use App\Http\Controllers\Pos\LicenseController;
use App\Http\Controllers\Pos\MyDeliveriesController;
use App\Http\Controllers\Pos\OrderController;
use App\Http\Controllers\Pos\PowerController;
use App\Http\Controllers\Pos\PrintController;
use App\Http\Controllers\Pos\RoomController;
use App\Http\Controllers\Pos\TakeawayOrderController;
use App\Http\Controllers\Pos\TicketController;
use App\Http\Controllers\Pos\UpdateController;
use App\Http\Controllers\Pos\VerifactuController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('api.health');
Route::get('/network', NetworkController::class)->name('api.network');

// Diagnóstico de la página /estado (solo pruebas, sin datos sensibles).
Route::prefix('diagnostico')->middleware('throttle:30,1')->group(function () {
    Route::post('/ping', [DiagnosticsController::class, 'ping'])->name('api.diagnostico.ping');
    Route::post('/imprimir', [DiagnosticsController::class, 'print'])->name('api.diagnostico.imprimir');
});

// --- TPV de sala ---------------------------------------------------------
Route::get('/staff', [AuthController::class, 'staff'])->name('pos.staff');
Route::post('/login-pin', [AuthController::class, 'login'])->name('pos.login');

// Personal de sala y repartidores: sesión y autorización de encargado.
Route::middleware(['auth:sanctum', 'pos.staff:any'])->group(function () {
    Route::get('/me', [AuthController::class, 'me'])->name('pos.me');
    Route::post('/logout', [AuthController::class, 'logout'])->name('pos.logout');
    Route::get('/managers', [AuthController::class, 'managers'])->name('pos.managers');
    Route::post('/authorize', [AuthController::class, 'grantAuthorization'])->middleware('throttle:30,1')->name('pos.authorize');

    // «Acerca de»: producto, fabricante, declaración responsable, textos legales y licencias.
    Route::get('/about', [AboutController::class, 'show'])->name('pos.about');
    Route::get('/about/declaracion/{version?}', [AboutController::class, 'declaration'])->where('version', '\d+\.\d+\.\d+')->name('pos.about.declaration');
    Route::get('/about/novedades', [AboutController::class, 'news'])->name('pos.about.news');
    Route::get('/about/licencias', [AboutController::class, 'licenses'])->name('pos.about.licenses');
    Route::get('/about/licencia', [AboutController::class, 'license'])->name('pos.about.license');
});

// Repartidor: solo sus repartos (el dinero se liquida en caja).
Route::middleware(['auth:sanctum', 'pos.staff:courier'])->prefix('my-deliveries')->group(function () {
    Route::get('/', [MyDeliveriesController::class, 'index'])->name('pos.my-deliveries');
    Route::post('/{order}/delivered', [MyDeliveriesController::class, 'delivered'])->name('pos.my-deliveries.delivered');
    Route::post('/{order}/not-delivered', [MyDeliveriesController::class, 'notDelivered'])->name('pos.my-deliveries.not-delivered');
});

Route::middleware(['auth:sanctum', 'pos.staff'])->group(function () {

    Route::get('/catalog', CatalogController::class)->name('pos.catalog');

    // Actualización pendiente (aviso tras el cierre Z).
    Route::get('/actualizacion', [UpdateController::class, 'show'])->name('pos.update.show');
    Route::post('/actualizacion/instalar', [UpdateController::class, 'install'])->name('pos.update.install');
    Route::post('/actualizacion/posponer', [UpdateController::class, 'postpone'])->name('pos.update.postpone');

    // Apagar o reiniciar el equipo (solo desde la caja del propio equipo).
    Route::get('/equipo/energia', [PowerController::class, 'show'])->name('pos.power.show');
    Route::post('/equipo/energia', [PowerController::class, 'store'])->name('pos.power.store');
    Route::get('/rooms', RoomController::class)->name('pos.rooms');

    Route::post('/tables/{table}/open', [OrderController::class, 'openTable'])->name('pos.tables.open');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('pos.orders.show');
    Route::patch('/orders/{order}', [OrderController::class, 'update'])->name('pos.orders.update');
    Route::post('/orders/{order}/lines', [OrderController::class, 'addLine'])->name('pos.orders.lines');
    Route::post('/orders/{order}/custom-lines', [OrderController::class, 'addCustomLine'])->name('pos.orders.custom-lines');
    Route::post('/orders/{order}/send', [OrderController::class, 'send'])->name('pos.orders.send');
    Route::post('/orders/{order}/move', [OrderController::class, 'move'])->name('pos.orders.move');
    Route::post('/orders/{order}/precheck', [OrderController::class, 'precheck'])->name('pos.orders.precheck');
    Route::post('/orders/{order}/join', [OrderController::class, 'join'])->name('pos.orders.join');
    Route::post('/orders/{order}/separate', [OrderController::class, 'separate'])->name('pos.orders.separate');
    Route::post('/orders/{order}/release', [OrderController::class, 'release'])->name('pos.orders.release');
    Route::patch('/orders/{order}/type', [OrderController::class, 'changeType'])->name('pos.orders.type');
    Route::patch('/order-lines/{line}', [OrderController::class, 'updateLine'])->name('pos.lines.update');
    Route::post('/order-lines/{line}/void', [OrderController::class, 'voidLine'])->name('pos.lines.void');

    // Clientes y zonas (llevar y domicilio)
    Route::get('/customers/lookup', [CustomerController::class, 'lookup'])->name('pos.customers.lookup');
    Route::post('/customers', [CustomerController::class, 'store'])->name('pos.customers.store');
    Route::patch('/customers/{customer}', [CustomerController::class, 'update'])->name('pos.customers.update');
    Route::post('/customers/{customer}/addresses', [CustomerController::class, 'addAddress'])->name('pos.customers.addresses');
    Route::get('/delivery-zones', [CustomerController::class, 'zones'])->name('pos.delivery-zones');

    // Destinatarios de factura (datos fiscales)
    Route::get('/billing-customers', [BillingCustomerController::class, 'index'])->name('pos.billing-customers.index');
    Route::post('/billing-customers', [BillingCustomerController::class, 'store'])->name('pos.billing-customers.store');
    Route::put('/billing-customers/{customer}', [BillingCustomerController::class, 'update'])->name('pos.billing-customers.update');

    // Pedidos para llevar y a domicilio
    Route::get('/takeaway-orders', [TakeawayOrderController::class, 'index'])->name('pos.takeaway.index');
    Route::post('/takeaway-orders', [TakeawayOrderController::class, 'store'])->name('pos.takeaway.store');
    Route::patch('/takeaway-orders/{order}', [TakeawayOrderController::class, 'update'])->name('pos.takeaway.update');
    Route::post('/takeaway-orders/{order}/status', [TakeawayOrderController::class, 'status'])->name('pos.takeaway.status');
    Route::post('/takeaway-orders/{order}/dispatch', [TakeawayOrderController::class, 'dispatch'])->name('pos.takeaway.dispatch');
    Route::post('/takeaway-orders/{order}/cancel', [TakeawayOrderController::class, 'cancel'])->name('pos.takeaway.cancel');
    Route::get('/couriers', [TakeawayOrderController::class, 'couriers'])->name('pos.couriers');
    Route::get('/couriers/settlement', [CourierController::class, 'index'])->name('pos.couriers.settlement');
    Route::post('/couriers/{courier}/float', [CourierController::class, 'giveFloat'])->name('pos.couriers.float');
    Route::post('/couriers/{courier}/settle', [CourierController::class, 'settle'])->name('pos.couriers.settle');
    Route::post('/takeaway-orders/{order}/not-delivered', [CourierController::class, 'notDelivered'])->name('pos.takeaway.not-delivered');
    Route::post('/takeaway-orders/{order}/repeat/{source}', [TakeawayOrderController::class, 'repeat'])->name('pos.takeaway.repeat');

    // Cobro, descuentos y división
    Route::post('/quick-sale', [CheckoutController::class, 'quickSale'])->name('pos.quick-sale');
    Route::post('/orders/{order}/checkout', [CheckoutController::class, 'checkout'])->name('pos.orders.checkout');
    Route::post('/orders/{order}/discount', [CheckoutController::class, 'discountOrder'])->name('pos.orders.discount');
    Route::post('/orders/{order}/split', [CheckoutController::class, 'split'])->name('pos.orders.split');
    Route::post('/order-lines/{line}/discount', [CheckoutController::class, 'discountLine'])->name('pos.lines.discount');
    Route::post('/order-lines/{line}/invite', [CheckoutController::class, 'inviteLine'])->name('pos.lines.invite');

    // Caja y tickets
    Route::get('/cash-session', [CashController::class, 'show'])->name('pos.cash.show');
    Route::post('/cash-session/open', [CashController::class, 'open'])->name('pos.cash.open');
    Route::post('/cash-session/close', [CashController::class, 'close'])->name('pos.cash.close');
    Route::post('/cash-session/print-x', [CashController::class, 'printX'])->name('pos.cash.print-x');
    Route::post('/drawer/open', [CashController::class, 'openDrawer'])->name('pos.drawer.open');
    Route::get('/tickets', [CashController::class, 'tickets'])->name('pos.tickets');
    Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('pos.tickets.show');
    Route::post('/tickets/{ticket}/reprint', [TicketController::class, 'reprint'])->name('pos.tickets.reprint');
    Route::post('/tickets/{ticket}/rectify', [TicketController::class, 'rectify'])->name('pos.tickets.rectify');
    Route::post('/tickets/{ticket}/exchange', [TicketController::class, 'exchange'])->name('pos.tickets.exchange');
    Route::post('/tickets/{ticket}/annul', [TicketController::class, 'annul'])->name('pos.tickets.annul');
    Route::get('/tickets/{ticket}/pdf', [TicketController::class, 'pdf'])->name('pos.tickets.pdf');
    Route::post('/tickets/{ticket}/email', [TicketController::class, 'email'])->name('pos.tickets.email');

    Route::get('/printers', [PrintController::class, 'printers'])->name('pos.printers');
    Route::get('/print-jobs/failed', [PrintController::class, 'failed'])->name('pos.print-jobs.failed');
    Route::get('/verifactu/status', [VerifactuController::class, 'status'])->name('pos.verifactu.status');
    Route::get('/licencia', [LicenseController::class, 'status'])->name('pos.license.status');
    Route::post('/print-jobs/{printJob}/retry', [PrintController::class, 'retry'])->name('pos.print-jobs.retry');
    Route::post('/print-jobs/{printJob}/redirect', [PrintController::class, 'redirect'])->name('pos.print-jobs.redirect');
});
