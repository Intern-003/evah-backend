<?php

use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\Admin\AdminChatbotController;
use App\Http\Controllers\Api\Admin\AdminOrderController;
use App\Http\Controllers\Api\Admin\AdminUserController;
use App\Http\Controllers\Api\Admin\CategoryController;
use App\Http\Controllers\Api\Admin\ChatController;
use App\Http\Controllers\Api\Admin\CouponController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\ManageproductController;
use App\Http\Controllers\Api\Admin\SettingController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\ChatbotController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\WishlistController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::get('/ha', function () {
    return 'running';
});

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// products
Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/new-arrivals', [ProductController::class, 'newArrivals']);
Route::get('/products/{id}', [ProductController::class, 'show']);
Route::get('/products/{id}/related', [ProductController::class, 'related']);

Route::get('/reviews', [ReviewController::class, 'allReviews']);
Route::get('/products/{id}/reviews', [ReviewController::class, 'productReviews']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/reviews', [ReviewController::class, 'store']);
    Route::delete('/reviews/{id}', [ReviewController::class, 'destroy']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    // cart
    Route::get('/cart', [CartController::class, 'viewCart']);
    Route::post('/cart/add', [CartController::class, 'addItem']);
    Route::put('/cart/item/{id}', [CartController::class, 'updateItem']);
    Route::delete('/cart/item/{id}', [CartController::class, 'removeItem']);
    Route::delete('/cart/clear', [CartController::class, 'clearCart']);
    Route::post('cart/add-set', [CartController::class, 'addSet']);

    // wishlist
    Route::get('/wishlist', [WishlistController::class, 'index']);
    Route::post('/wishlist/add', [WishlistController::class, 'add']);
    Route::delete('/wishlist/{id}', [WishlistController::class, 'remove']);

    Route::get('/profile', [ProfileController::class, 'profile']);
    Route::put('/profile/update', [ProfileController::class, 'update']);

    Route::get('/addresses', [AddressController::class, 'index']);
    Route::post('/addresses', [AddressController::class, 'store']);
    Route::delete('/addresses/{id}', [AddressController::class, 'destroy']);

    // USER (frontend)
    Route::get('/settings', [SettingController::class, 'index']);

    Route::post('/orders', [OrderController::class, 'store']);
    Route::get('/orders', [OrderController::class, 'myOrders']);
    Route::get('/orders/{id}', [OrderController::class, 'show']);
    Route::put('/orders/{id}/cancel', [OrderController::class, 'cancel']);
    Route::get('/orders/{id}/invoice', [OrderController::class, 'invoice']);

    // cancel payment -> checkout
    Route::post('/payment/confirm/{orderId}', [OrderController::class, 'confirm']);
    // qr generate
    // Route::post('/generate-qr', [QRCodeController::class, 'generateQR']);

    // USER side
    Route::post('/chat/send', [ChatController::class, 'sendMessage']);
    Route::get('/chat/messages', [ChatController::class, 'getUserMessages']);

    Route::post('/apply-coupon', [CouponController::class, 'applyCoupon']);
});

Route::get('/coupons', [CouponController::class, 'getActiveCoupons']);
Route::get('/coupons/{code}', [CouponController::class, 'getCoupon']);

Route::middleware(['auth:sanctum', 'admin'])
    ->prefix('admin')
    ->group(function () {

        Route::get('/categories', [CategoryController::class, 'index']);
        Route::post('/categories', [CategoryController::class, 'store']);
        Route::delete('/categories/{id}', [CategoryController::class, 'destroy']);

        Route::post('/products', [ManageproductController::class, 'store']);
        Route::post('/products/{id}', [ManageproductController::class, 'update']);
        Route::delete('/products/{id}', [ManageproductController::class, 'destroy']);

        Route::get('/users', [AdminUserController::class, 'index']);
        Route::get('/users/count', [AdminUserController::class, 'count']);

        Route::middleware(['auth:sanctum', 'admin']);

        Route::get('/chatbot', [AdminChatbotController::class, 'index']);
        Route::post('/chatbot', [AdminChatbotController::class, 'store']);
        Route::put('/chatbot/{id}', [AdminChatbotController::class, 'update']);
        Route::delete('/chatbot/{id}', [AdminChatbotController::class, 'destroy']);

        Route::get('/orders', [AdminOrderController::class, 'adminOrders']);
        Route::get('/orders/{id}', [AdminOrderController::class, 'adminShow']);
        Route::put('/orders/{id}/status', [AdminOrderController::class, 'updateStatus']);

        Route::get('/coupons', [CouponController::class, 'index']);
        Route::post('/coupons', [CouponController::class, 'store']);
        Route::put('/coupons/{id}', [CouponController::class, 'update']);
        Route::delete('/coupons/{id}', [CouponController::class, 'destroy']);

        Route::get('/dashboard', [DashboardController::class, 'index']);
        Route::put('/set-settings', [SettingController::class, 'update']);
    });

Route::get('/chat/questions', [ChatbotController::class, 'questions']);
Route::get('/chat/answer/{id}', [ChatbotController::class, 'answer']);

// ADMIN side
Route::get('/admin/chat/messages', [ChatController::class, 'getAllMessages']);
Route::post('/admin/chat/reply/{id}', [ChatController::class, 'replyMessage']);
