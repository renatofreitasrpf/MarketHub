<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AdminCategoryController;
use App\Http\Controllers\AdminProductController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CashRegisterMovementController;
use App\Http\Controllers\CashRegisterShiftController;
use App\Http\Controllers\CatalogCategoryController;
use App\Http\Controllers\CatalogProductController;
use App\Http\Controllers\CustomerProfileController;
use App\Http\Controllers\EmployeeRoleController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\OperationalReportController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PosSaleController;
use App\Http\Controllers\StoreCatalogOfferController;
use App\Http\Controllers\StoreOrderOperationsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json(['status' => 'ok']);
})->name('health');

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum')->name('v1.user');

Route::prefix('v1/auth')->name('v1.auth.')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:register')
        ->name('register');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])
        ->middleware('throttle:password-reset')
        ->name('password.email');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:password-reset')
        ->name('password.update');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::patch('/profile', [CustomerProfileController::class, 'update'])->name('profile.update');
        Route::get('/addresses', [CustomerProfileController::class, 'addresses'])->name('addresses.index');
        Route::post('/addresses', [CustomerProfileController::class, 'storeAddress'])->name('addresses.store');
        Route::patch('/addresses/{address}', [CustomerProfileController::class, 'updateAddress'])->name('addresses.update');
        Route::delete('/addresses/{address}', [CustomerProfileController::class, 'destroyAddress'])->name('addresses.destroy');
    });
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/v1/stores/{store:slug}/orders', [OrderController::class, 'store'])
        ->name('v1.stores.orders.store');
    Route::get('/v1/orders', [OrderController::class, 'index'])
        ->name('v1.orders.index');
    Route::get('/v1/orders/{order}', [OrderController::class, 'show'])
        ->name('v1.orders.show');
});

Route::prefix('v1/stores/{store:slug}/orders')
    ->middleware('auth:sanctum')
    ->name('v1.stores.orders.')
    ->group(function (): void {
        Route::get('/', [StoreOrderOperationsController::class, 'index'])
            ->middleware('store.permission:orders.view')
            ->name('index');
        Route::get('/{order}', [StoreOrderOperationsController::class, 'show'])
            ->middleware('store.permission:orders.view')
            ->name('show');
        Route::patch('/{order}/status', [StoreOrderOperationsController::class, 'updateStatus'])
            ->middleware('store.permission:orders.manage')
            ->name('status.update');
    });

Route::prefix('v1/stores/{store:slug}/cash-register-shifts')
    ->middleware(['auth:sanctum', 'store.permission:pos.operate'])
    ->name('v1.stores.cash-register-shifts.')
    ->group(function (): void {
        Route::get('/current', [CashRegisterShiftController::class, 'current'])->name('current');
        Route::post('/', [CashRegisterShiftController::class, 'open'])->name('open');
        Route::get('/{shift}/movements', [CashRegisterMovementController::class, 'index'])
            ->name('movements.index');
        Route::post('/{shift}/movements', [CashRegisterMovementController::class, 'store'])
            ->name('movements.store');
        Route::post('/{shift}/close', [CashRegisterShiftController::class, 'close'])->name('close');
    });

Route::post('/v1/stores/{store:slug}/pos/sales', [PosSaleController::class, 'store'])
    ->middleware(['auth:sanctum', 'store.permission:pos.operate'])
    ->name('v1.stores.pos.sales.store');

Route::put('/v1/stores/{store:slug}/employees/{employee}/roles', [EmployeeRoleController::class, 'update'])
    ->middleware(['auth:sanctum', 'store.permission:staff.manage'])
    ->name('v1.stores.employees.roles.update');

Route::prefix('v1/admin')
    ->middleware(['auth:sanctum', 'can:catalog.manage'])
    ->name('v1.admin.catalog.')
    ->group(function (): void {
        Route::apiResource('categories', AdminCategoryController::class)
            ->only(['index', 'store', 'update']);
        Route::apiResource('products', AdminProductController::class)
            ->only(['index', 'store', 'update']);
    });

Route::prefix('v1/stores/{store:slug}/catalog/offers')
    ->middleware(['auth:sanctum', 'store.permission:catalog.manage'])
    ->name('v1.stores.catalog.offers.')
    ->group(function (): void {
        Route::get('/', [StoreCatalogOfferController::class, 'index'])->name('index');
        Route::post('/', [StoreCatalogOfferController::class, 'store'])->name('store');
        Route::patch('/{offer}', [StoreCatalogOfferController::class, 'update'])->name('update');
    });

Route::prefix('v1/stores/{store:slug}/inventory')
    ->middleware('auth:sanctum')
    ->name('v1.stores.inventory.')
    ->group(function (): void {
        Route::get('/', [InventoryController::class, 'index'])
            ->middleware('store.permission:inventory.view')
            ->name('index');
        Route::get('/movements', [InventoryController::class, 'movements'])
            ->middleware('store.permission:inventory.view')
            ->name('movements.index');
        Route::post('/{storeProduct}/movements', [InventoryController::class, 'recordMovement'])
            ->middleware('store.permission:inventory.manage')
            ->name('movements.store');
        Route::patch('/{storeProduct}/threshold', [InventoryController::class, 'updateThreshold'])
            ->middleware('store.permission:inventory.manage')
            ->name('threshold.update');
    });

Route::prefix('v1/stores/{store:slug}/reports')
    ->middleware(['auth:sanctum', 'store.permission:reports.view'])
    ->name('v1.stores.reports.')
    ->group(function (): void {
        Route::get('/sales', [OperationalReportController::class, 'sales'])->name('sales');
        Route::get('/top-products', [OperationalReportController::class, 'topProducts'])
            ->name('top-products');
        Route::get('/inventory', [OperationalReportController::class, 'inventory'])->name('inventory');
    });

Route::get('/v1/stores/{store:slug}/activity', [ActivityLogController::class, 'index'])
    ->middleware(['auth:sanctum', 'store.permission:reports.view'])
    ->name('v1.stores.activity.index');

Route::prefix('v1/stores/{store:slug}')->group(function () {
    Route::get('/categories', [CatalogCategoryController::class, 'index'])
        ->name('v1.stores.categories.index');
    Route::get('/products', [CatalogProductController::class, 'index'])
        ->name('v1.stores.products.index');
    Route::get('/products/{product}', [CatalogProductController::class, 'show'])
        ->name('v1.stores.products.show');
});
