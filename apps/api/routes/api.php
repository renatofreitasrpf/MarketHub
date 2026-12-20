<?php

use App\Http\Controllers\CatalogCategoryController;
use App\Http\Controllers\CatalogProductController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json(['status' => 'ok']);
})->name('health');

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1/stores/{store:slug}')->group(function () {
    Route::get('/categories', [CatalogCategoryController::class, 'index'])
        ->name('v1.stores.categories.index');
    Route::get('/products', [CatalogProductController::class, 'index'])
        ->name('v1.stores.products.index');
    Route::get('/products/{product}', [CatalogProductController::class, 'show'])
        ->name('v1.stores.products.show');
});
