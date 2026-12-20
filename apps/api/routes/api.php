<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogCategoryController;
use App\Http\Controllers\CatalogProductController;
use App\Http\Controllers\EmployeeRoleController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json(['status' => 'ok']);
})->name('health');

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1/auth')->name('v1.auth.')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:register')
        ->name('register');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/me', [AuthController::class, 'me'])->name('me');
    });
});

Route::put('/v1/stores/{store:slug}/employees/{employee}/roles', [EmployeeRoleController::class, 'update'])
    ->middleware(['auth:sanctum', 'store.permission:staff.manage'])
    ->name('v1.stores.employees.roles.update');

Route::prefix('v1/stores/{store:slug}')->group(function () {
    Route::get('/categories', [CatalogCategoryController::class, 'index'])
        ->name('v1.stores.categories.index');
    Route::get('/products', [CatalogProductController::class, 'index'])
        ->name('v1.stores.products.index');
    Route::get('/products/{product}', [CatalogProductController::class, 'show'])
        ->name('v1.stores.products.show');
});
