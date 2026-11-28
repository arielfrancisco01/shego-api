<?php

use App\Modules\Cart\Http\Controllers\CartController;
use App\Modules\Catalog\Http\Controllers\CategoryController;
use App\Modules\Catalog\Http\Controllers\FavoriteController;
use App\Modules\Catalog\Http\Controllers\ProductController;
use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Http\Controllers\EmailVerificationController;
use App\Modules\Identity\Http\Controllers\MeController;
use App\Modules\Identity\Http\Controllers\PasswordResetController;
use App\Modules\Geo\Http\Controllers\ProvinceController;
use App\Modules\Geo\Http\Controllers\ReverseGeocodeController;
use App\Modules\Identity\Http\Controllers\AddressController;
use App\Modules\Orders\Http\Controllers\CheckoutController;
use App\Modules\Orders\Http\Controllers\OrderController;
use App\Modules\Shipping\Http\Controllers\CourierDeliveryController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:api')->group(function () {

    Route::get('geo/provinces', [ProvinceController::class, 'index']);

    Route::prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
        Route::post('logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

        Route::post('forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:6,1');
        Route::post('reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:6,1');

        Route::get('email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
            ->middleware(['signed', 'throttle:6,1'])
            ->name('verification.verify');
        Route::post('email/verification-notification', [EmailVerificationController::class, 'resend'])
            ->middleware(['auth:sanctum', 'throttle:6,1']);
    });

    Route::middleware('auth:sanctum')->prefix('me')->group(function () {
        Route::get('/', [MeController::class, 'show']);
        Route::patch('/', [MeController::class, 'update']);
        Route::put('password', [MeController::class, 'password']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('cart', [CartController::class, 'show']);
        Route::put('cart/items', [CartController::class, 'setItem']);
        Route::delete('cart', [CartController::class, 'clear']);
        Route::post('cart/merge', [CartController::class, 'merge']);

        Route::get('me/favorites', [FavoriteController::class, 'index']);
        Route::post('me/favorites/merge', [FavoriteController::class, 'merge']);
        Route::put('me/favorites/{slug}', [FavoriteController::class, 'store']);
        Route::delete('me/favorites/{slug}', [FavoriteController::class, 'destroy']);

        // Moradas
        Route::get('me/addresses', [AddressController::class, 'index']);
        Route::post('me/addresses', [AddressController::class, 'store']);
        Route::put('me/addresses/{id}', [AddressController::class, 'update']);
        Route::put('me/addresses/{id}/default', [AddressController::class, 'setDefault']);
        Route::delete('me/addresses/{id}', [AddressController::class, 'destroy']);
        Route::get('geo/reverse', [ReverseGeocodeController::class, 'show'])->middleware('throttle:20,1');

        // Checkout e encomendas do cliente
        Route::post('checkout', [CheckoutController::class, 'store'])->middleware('throttle:10,1');
        Route::get('me/orders', [OrderController::class, 'index']);
        Route::get('me/orders/{number}', [OrderController::class, 'show']);
        Route::post('me/orders/{number}/cancel', [OrderController::class, 'cancel']);

        // Entregador (papel "courier")
        Route::get('courier/deliveries', [CourierDeliveryController::class, 'index']);
        Route::get('courier/deliveries/{number}', [CourierDeliveryController::class, 'show']);
        Route::post('courier/deliveries/{number}/claim', [CourierDeliveryController::class, 'claim']);
        Route::post('courier/deliveries/{number}/pickups/{sellerOrder}', [CourierDeliveryController::class, 'pickup']);
        Route::post('courier/deliveries/{number}/confirm', [CourierDeliveryController::class, 'confirm']);
    });

    Route::get('categories', [CategoryController::class, 'index']);
    Route::get('products', [ProductController::class, 'index']);
    Route::get('products/{slug}', [ProductController::class, 'show']);
    Route::get('products/{slug}/related', [ProductController::class, 'related']);
});
