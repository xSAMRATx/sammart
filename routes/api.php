<?php
use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\WishlistController;
use Illuminate\Support\Facades\Route;

// Public catalog
Route::get('/home',[CatalogController::class,'home']);
Route::get('/categories',[CatalogController::class,'categories']);
Route::get('/products',[CatalogController::class,'products']);
Route::get('/products/{product:slug}',[CatalogController::class,'product']);

// Auth
Route::post('/register',[AuthController::class,'register'])->middleware('throttle:register');
Route::post('/login',[AuthController::class,'login'])->middleware('throttle:login');
Route::post('/forgot-password',[AuthController::class,'forgotPassword'])->middleware('throttle:password-reset');
Route::post('/reset-password',[AuthController::class,'resetPassword'])->middleware('throttle:password-reset');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me',[AuthController::class,'me']);
    Route::post('/logout',[AuthController::class,'logout']);
    Route::get('/cart',[CartController::class,'index']);
    Route::post('/cart',[CartController::class,'store']);
    Route::patch('/cart/{cartItem}',[CartController::class,'update']);
    Route::delete('/cart/{cartItem}',[CartController::class,'destroy']);
    Route::post('/cart/summary',[CartController::class,'summary']);
    Route::get('/orders',[OrderController::class,'index']);
    Route::post('/orders',[OrderController::class,'store']);
    Route::get('/orders/{order}',[OrderController::class,'show']);
    Route::post('/orders/{order}/cancel',[OrderController::class,'cancel']);
    Route::get('/orders/{order}/invoice',[OrderController::class,'invoice']);
    Route::get('/wishlist',[WishlistController::class,'index']);
    Route::post('/wishlist/{product}',[WishlistController::class,'toggle']);
    Route::post('/products/{product}/reviews',[ReviewController::class,'store']);
    Route::post('/orders/{order}/stripe-checkout',[PaymentController::class,'checkout']);
    Route::get('/addresses',[AddressController::class,'index']);
    Route::post('/addresses',[AddressController::class,'store']);
    Route::patch('/addresses/{address}',[AddressController::class,'update']);
    Route::delete('/addresses/{address}',[AddressController::class,'destroy']);
});

Route::post('/stripe/webhook',[PaymentController::class,'webhook']);

// Admin
Route::middleware(['auth:sanctum','admin'])->prefix('admin')->group(function () {
    Route::get('/dashboard',[AdminController::class,'dashboard']);
    Route::get('/products',[AdminController::class,'products']);
    Route::post('/products',[AdminController::class,'storeProduct']);
    Route::patch('/products/{product}',[AdminController::class,'updateProduct']);
    Route::delete('/products/{product}',[AdminController::class,'destroyProduct']);
    Route::post('/products/{product}/variants',[AdminController::class,'storeVariant']);
    Route::patch('/products/{product}/variants/{variant}',[AdminController::class,'updateVariant']);
    Route::delete('/products/{product}/variants/{variant}',[AdminController::class,'destroyVariant']);
    Route::get('/orders',[AdminController::class,'orders']);
    Route::patch('/orders/{order}/status',[AdminController::class,'updateOrderStatus']);
    Route::get('/categories',[AdminController::class,'categories']);
    Route::post('/categories',[AdminController::class,'storeCategory']);
    Route::get('/coupons',[AdminController::class,'coupons']);
    Route::post('/coupons',[AdminController::class,'storeCoupon']);
    Route::patch('/coupons/{coupon}',[AdminController::class,'updateCoupon']);
    Route::delete('/coupons/{coupon}',[AdminController::class,'destroyCoupon']);
    Route::patch('/categories/{category}',[AdminController::class,'updateCategory']);
    Route::delete('/categories/{category}',[AdminController::class,'destroyCategory']);
    Route::get('/analytics',[AdminController::class,'analytics']);
    Route::get('/customers',[AdminController::class,'customers']);
    Route::get('/settings',[AdminController::class,'settings']);
    Route::patch('/settings',[AdminController::class,'updateSettings']);
});
