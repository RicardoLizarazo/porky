<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\CashCloseController;
use App\Http\Controllers\Auth\CustomerAuthController;
use App\Livewire\Reports\ReportsModule;
use App\Http\Controllers\VitrinaQuickOpenController;

// Pagina inicial login
Route::get('/', function () {
    return view('auth.login');
})->name('root');

Route::prefix('customer')->group(function () {
    Route::get('/login', [CustomerAuthController::class, 'showLogin'])
        ->name('customer.login');

    Route::post('/login', [CustomerAuthController::class, 'login'])
        ->name('customer.login.post');
        
    Route::get('/register', [CustomerAuthController::class, 'showRegister'])
        ->name('customer.register');

    Route::post('/register', [CustomerAuthController::class, 'register'])
        ->name('customer.register.post');

    Route::post('/logout', [CustomerAuthController::class, 'logout'])
        ->name('customer.logout');
});


Route::middleware('auth:customer')->group(function () {
    Route::get('/mis-pedidos', function () {
        return view('livewire.customer-orders');
    })->name('customer.orders');
}); 

Route::middleware(['auth.any'])->group(function () {
    Route::get('/menu', fn() => view('livewire.menu'))->name('menu');
});

Route::middleware(['web', 'auth'])
    ->get('/pos/vitrina/{station}', [VitrinaQuickOpenController::class, 'open'])
    ->name('pos.vitrina');


Route::post('/logout-any', function (Request $request) {

    $redirect = '/';

    if (Auth::guard('customer')->check()) {
        Auth::guard('customer')->logout();
        $redirect = route('customer.login');
    }

    elseif (Auth::check()) {
        Auth::logout();
        $redirect = '/login';
    }

    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect($redirect);

})->name('logout.any');

Auth::routes();

Route::get('/orders/{order}/invoice', [OrderController::class, 'invoice'])->name('orders.invoice');
Route::get('/orders/{order}/invoice-pdf', [OrderController::class, 'invoicePdf'])->name('orders.invoice.pdf');
Route::get('/orders/{order}/ticket', [OrderController::class, 'ticket'])->name('orders.ticket');
Route::get('/orders/{order}/tableTicket', [OrderController::class, 'tableTicket'])->name('orders.tableTicket');

// COCINA — Board (TV): sin auth a propósito, la pantalla se conecta
// por HDMI y no puede iniciar sesión. Es solo visualización, no
// permite ninguna acción que escriba datos.
Route::get('/kitchen-board/{station}', fn ($station) =>
    view(
        'livewire.restaurante.kitchen-board',
        compact('station')
    ))->name('kitchen.board');

// Rutas protegidas (solo si hay sesion web activa)
Route::middleware(['auth'])->group(function () {
    Route::get('/home', [App\Http\Controllers\HomeController::class, 'index'])->name('home');
    Route::get('/dashboard', fn() => view('livewire.dashboard'))->name('dashboard');
    Route::get('/orders', fn() => view('livewire.orders'))->name('orders');
    Route::get('/customers', fn() => view('livewire.customers'))->name('customers');
    Route::get('/locations', fn() => view('livewire.locations'))->name('locations');
    Route::get('/floors', fn() => view('livewire.floors'))->name('floors');
    Route::get('/tables', fn() => view('livewire.tables'))->name('tables');
    Route::get('/cash-registers', fn() => view('livewire.cash-registers'))->name('cash-registers');
    Route::get('/delivery-payment-methods', fn() => view('livewire.delivery-payment-methods'))->name('delivery-payment-methods');
    Route::get('/delivery-close/print', [App\Http\Controllers\DeliveryCloseController::class, 'print'])->name('delivery-close.print');
    Route::get('/floor-map', fn() => view('livewire.floor-map'))->name('floor-map');
    Route::get('/categories', fn() => view('livewire.categories'))->name('categories');
    Route::get('/products', fn() => view('livewire.products'))->name('products');
    Route::get('/users', fn() => view('livewire.users'))->name('users');
    Route::get('/roles', fn() => view('livewire.roles'))->name('roles');
    Route::get('/permissions', fn() => view('livewire.permissions'))->name('permissions');
    Route::get('/audit-logs', fn() => view('livewire.audit-logs'))->name('audit-logs');

    // Inventario (Fase 4 — Entrega 1)
    Route::get('/units', fn() => view('livewire.inventory.units'))->name('units');
    Route::get('/inventory-items', fn() => view('livewire.inventory.inventory-items'))->name('inventory-items');
    Route::get('/suppliers', fn() => view('livewire.inventory.suppliers'))->name('suppliers');
    Route::get('/purchases', fn() => view('livewire.inventory.purchases'))->name('purchases');
    Route::get('/purchase-returns', fn() => view('livewire.inventory.purchase-returns'))->name('purchase-returns');
    Route::get('/inventory-movements', fn() => view('livewire.inventory.movements'))->name('inventory-movements');
    Route::get('/inventory-traceability', fn() => view('livewire.inventory.inventory-traceability'))->name('inventory-traceability');
    Route::get('/price-history', fn() => view('livewire.inventory.price-history'))->name('price-history');
    Route::get('/inventory-sync-issues', fn() => view('livewire.inventory.sync-issues'))->name('inventory-sync-issues');
    Route::get('/dish-costs', fn() => view('livewire.inventory.dish-costs'))->name('dish-costs');
    Route::get('/mermas', fn() => view('livewire.inventory.mermas'))->name('mermas');
    Route::get('/despostes', fn() => view('livewire.inventory.despostes'))->name('despostes');
    Route::get('/production-batches', fn() => view('livewire.inventory.production-batches'))->name('production-batches');

    // Inventario (Fase 4 — Entrega 5)
    Route::get('/inventory-weeks', fn() => view('livewire.inventory.inventory-weeks'))->name('inventory-weeks');
    Route::get('/inventory-weeks/{week}/count', function (\App\Models\InventoryWeek $week) {
        return view('livewire.inventory.inventory-week-counts', compact('week'));
    })->name('inventory-weeks.count');
    Route::get('/inventory-weeks/{inventoryWeek}/count-sheet', [App\Http\Controllers\InventoryWeekController::class, 'countSheet'])->name('inventory-weeks.count-sheet');
    Route::get('/weekly-profit-report', fn() => view('livewire.inventory.weekly-profit-report'))->name('weekly-profit-report');
    Route::get('/waste-report', fn() => view('livewire.inventory.waste-report'))->name('waste-report');

    Route::get('/pos/{order}', function (\App\Models\Order $order) {
        return view('livewire.pos-order', compact('order'));
    })->name('pos.show');

    Route::get('/product-rules', fn() => view('livewire.product-rules'))->name('product-rules');
    Route::get('/picada-components', fn() => view('livewire.picada-components'))->name('picada-components');

    //POS
    Route::get('/cash/open', fn() => view('livewire.cash.open'))->name('cash.open');
    Route::get('/cashier', fn() => view('livewire.cashier.dashboard'))->name('cashier.dashboard');
    Route::get('/cashier/orders', fn() => view('livewire.cashier-orders'))->name('cash.orders');
    Route::get('/cash/close', fn() => view('livewire.cash.close'))->name('cash.close');
    Route::get('cash/close/{cashSession}/print', [CashCloseController::class, 'print'])->name('cash.close.print')->middleware('auth');

    // COCINA — Despacho: SÍ requiere auth, porque aquí el staff marca
    // pedidos como listos (una acción que escribe datos).
    Route::get('/kitchen-dispatch/{station}', fn ($station) =>
        view(
            'livewire.restaurante.kitchen-dispatch',
            compact('station')
        ))->name('kitchen.dispatch');
    
    Route::get('/kitchen-dispatch-history', fn() => view('livewire.restaurante.kitchen-dispatch-history'))->name('kitchen.dispatch.history');


    // REPORTES
    Route::get('/reports', fn() => view('reports'))->name('reports');
    Route::get('/reports/{type}', function ($type) {
        request()->merge(['type' => $type]);
        return view('reports');
    })->name('reports.type');
    
    // REPORTES ADMINISTRATIVOS RESTAURANTE
    Route::prefix('restaurant-reports')->name('restaurant.reports.')->group(function () {
        Route::get('/', fn() => view('restaurant-reports.dashboard'))
            ->name('dashboard');

        Route::get('/waiter', fn() => view('restaurant-reports.waiter'))
            ->name('waiter');
        
        Route::get('/floor', fn() => view('restaurant-reports.floor'))
        ->name('floor');

        Route::get('/table', fn() => view('restaurant-reports.table'))
        ->name('table');

        Route::get('/order-type', fn() => view('restaurant-reports.order-type'))
        ->name('order-type');

        // Historial de cierres de caja (información financiera sensible: se
        // valida el permiso también en la ruta, no solo en el menú)
        Route::get('/cash-closings', fn() => view('restaurant-reports.cash-closing'))
            ->middleware('can:restaurant_reports.cash_closings')
            ->name('cash-closings');
    });

    Route::get('/routes', function () {return view('routes.index');})->name('routes.index');
});