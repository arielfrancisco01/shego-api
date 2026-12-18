<?php

use App\Modules\Admin\Http\Controllers\AdminController;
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
use App\Modules\Seller\Http\Controllers\SellerController;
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

        // ── Vendedor ──────────────────────────────────────────────
        Route::middleware('auth:sanctum')->prefix('seller')->group(function () {
            Route::get('stores', [SellerController::class, 'stores']);
            Route::get('dashboard', [SellerController::class, 'dashboard']);
            Route::put('stores/{storePublicId}', [SellerController::class, 'updateStore']);
            Route::get('stores/{storePublicId}/products', [SellerController::class, 'products']);
            Route::post('stores/{storePublicId}/products', [SellerController::class, 'createProduct']);
            Route::put('stores/{storePublicId}/products/{productPublicId}', [SellerController::class, 'updateProduct']);
            Route::delete('stores/{storePublicId}/products/{productPublicId}', [SellerController::class, 'deleteProduct']);
            Route::post('stores/{storePublicId}/products/{productPublicId}/images', [SellerController::class, 'uploadImage']);
            Route::put('stores/{storePublicId}/products/{productPublicId}/images/{imageId}/cover', [SellerController::class, 'setCover'])->whereNumber('imageId');
            Route::delete('stores/{storePublicId}/products/{productPublicId}/images/{imageId}', [SellerController::class, 'deleteImage'])->whereNumber('imageId');
            Route::post('stores/{storePublicId}/products/{productPublicId}/stock', [SellerController::class, 'adjustStock']);
            Route::get('stores/{storePublicId}/orders', [SellerController::class, 'orders']);
            Route::get('stores/{storePublicId}/inventory', [SellerController::class, 'inventory']);
        });

        // ── Administração ─────────────────────────────────────────
        Route::middleware('auth:sanctum')->prefix('admin')->group(function () {
            Route::get('dashboard', [AdminController::class, 'dashboard']);
            Route::get('users', [AdminController::class, 'users']);
            Route::put('users/{publicId}', [AdminController::class, 'updateUser']);
            Route::get('stores', [AdminController::class, 'stores']);
            Route::post('stores', [AdminController::class, 'createStore']);
            Route::put('stores/{publicId}', [AdminController::class, 'updateStore']);
            Route::get('hubs', [AdminController::class, 'hubs']);
            Route::post('hubs', [AdminController::class, 'createHub']);
            Route::put('hubs/{publicId}', [AdminController::class, 'updateHub']);
            Route::put('stores/{publicId}/members', [AdminController::class, 'addStoreMember']);
            Route::get('products', [AdminController::class, 'products']);
            Route::put('products/{publicId}', [AdminController::class, 'updateProduct']);
            Route::get('categories', [AdminController::class, 'categories']);
            Route::post('categories', [AdminController::class, 'createCategory']);
            Route::put('categories/{slug}', [AdminController::class, 'updateCategory']);
            Route::delete('categories/{slug}', [AdminController::class, 'deleteCategory']);
            Route::get('orders', [AdminController::class, 'orders']);
            Route::get('commissions', [AdminController::class, 'commissions']);
            Route::put('commissions/rate', [AdminController::class, 'updateCommissionRate']);
            Route::get('payments', [AdminController::class, 'payments']);
        });
    });

    Route::get('categories', [CategoryController::class, 'index']);
    Route::get('products', [ProductController::class, 'index']);
    Route::get('products/{slug}', [ProductController::class, 'show']);
    Route::get('products/{slug}/related', [ProductController::class, 'related']);
});
