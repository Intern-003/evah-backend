<?php

use Illuminate\Support\Facades\Route;

// Controllers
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
use App\Http\Controllers\Api\Admin\AdminDelhiveryController;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\ChatbotController;
use App\Http\Controllers\Api\DelhiveryController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\WishlistController;

use App\Http\Controllers\Api\AirpayController;
use App\Http\Controllers\Api\AirpayCallbackController;
use App\Http\Controllers\Api\AirpayStatusController;

use App\Http\Controllers\Api\BlogController;

use App\Http\Controllers\Api\PhonePeController;
use App\Http\Controllers\Api\SubscriptionController;


/*
|--------------------------------------------------------------------------
| Basic / Health Check
|--------------------------------------------------------------------------
*/

Route::get('/ha', function () {
    return response()->json([
        'success' => true,
        'message' => 'API is running',
    ]);
});


/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('/reset-password', [AuthController::class, 'resetPassword']);
Route::post('/subscribe', [SubscriptionController::class, 'store']);

/*
|--------------------------------------------------------------------------
| Products - Public
|--------------------------------------------------------------------------
*/

Route::get('/products/new-arrivals', [ProductController::class, 'newArrivals']);
Route::get('/products',              [ProductController::class, 'index']);
Route::get('/products/{id}',         [ProductController::class, 'show']);
Route::get('/products/{id}/related', [ProductController::class, 'related']);

/*
|--------------------------------------------------------------------------
| Reviews - Public
|--------------------------------------------------------------------------
*/

Route::get('/reviews',               [ReviewController::class, 'allReviews']);
Route::get('/products/{id}/reviews', [ReviewController::class, 'productReviews']);

/*
|--------------------------------------------------------------------------
| Reviews - Authenticated
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/reviews',        [ReviewController::class, 'store']);
    Route::delete('/reviews/{id}', [ReviewController::class, 'destroy']);
});


/*
|--------------------------------------------------------------------------
| Delhivery — Public
|--------------------------------------------------------------------------
| Public pincode serviceability + TAT + diagnostic.
| No auth required (used in checkout pincode widget).
*/

// Route::prefix('delhivery')->group(function () {
//     Route::post('/check-pincode',  [DelhiveryController::class, 'checkPincode']);
//     Route::post('/tat',            [DelhiveryController::class, 'getTat']);
//     Route::post('/check-delivery', [DelhiveryController::class, 'checkDelivery']);
//     Route::get('/diagnose',        [DelhiveryController::class, 'diagnose']);
// });

Route::prefix('delhivery')->group(function () {
    Route::post('/check-pincode',  [DelhiveryController::class, 'checkPincode']);
    Route::post('/tat',            [DelhiveryController::class, 'getTat']);
    Route::post('/check-delivery', [DelhiveryController::class, 'checkDelivery']);
    Route::get('/diagnose',        [DelhiveryController::class, 'diagnose']);
    
    // 🆕 NEW — public shipping cost calculator
    Route::post('/calculate-shipping-cost', [DelhiveryController::class, 'calculateShippingCost']);
});


/*
|--------------------------------------------------------------------------
| Authenticated User APIs
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Authentication
    |--------------------------------------------------------------------------
    */

    Route::post('/logout', [AuthController::class, 'logout']);


    /*
    |--------------------------------------------------------------------------
    | Cart
    |--------------------------------------------------------------------------
    */

    Route::get('/cart',                [CartController::class, 'viewCart']);
    Route::post('/cart/add',           [CartController::class, 'addItem']);
    Route::put('/cart/item/{id}',      [CartController::class, 'updateItem']);
    Route::delete('/cart/item/{id}',   [CartController::class, 'removeItem']);
    Route::delete('/cart/clear',       [CartController::class, 'clearCart']);
    Route::post('/cart/add-set',       [CartController::class, 'addSet']);
    /*
    |--------------------------------------------------------------------------
    | Wishlist
    |--------------------------------------------------------------------------
    */
    Route::get('/wishlist',           [WishlistController::class, 'index']);
    Route::post('/wishlist/add',      [WishlistController::class, 'add']);
    Route::delete('/wishlist/{id}',   [WishlistController::class, 'remove']);
    /*
    |--------------------------------------------------------------------------
    | Profile
    |--------------------------------------------------------------------------
    */
    Route::get('/profile',        [ProfileController::class, 'profile']);
    Route::put('/profile/update', [ProfileController::class, 'update']);
    /*
    |--------------------------------------------------------------------------
    | Addresses
    |--------------------------------------------------------------------------
    */
    Route::get('/addresses',          [AddressController::class, 'index']);
    Route::post('/addresses',         [AddressController::class, 'store']);
    Route::delete('/addresses/{id}',  [AddressController::class, 'destroy']);
    /*
    |--------------------------------------------------------------------------
    | Settings
    |--------------------------------------------------------------------------
    */

    Route::get('/settings', [SettingController::class, 'index']);
    /*
    |--------------------------------------------------------------------------
    | Orders
    |--------------------------------------------------------------------------
    */

    Route::post('/orders',              [OrderController::class, 'store']);
    Route::get('/orders',               [OrderController::class, 'myOrders']);
    Route::get('/orders/{id}',          [OrderController::class, 'show']);
    Route::put('/orders/{id}/cancel',   [OrderController::class, 'cancel']);
    Route::get('/orders/{id}/invoice',  [OrderController::class, 'invoice']);


    /*
    |--------------------------------------------------------------------------
    | Payment Confirmation
    |--------------------------------------------------------------------------
    */

    Route::post('/payment/confirm/{orderId}', [OrderController::class, 'confirm']);


    /*
    |--------------------------------------------------------------------------
    | User Chat
    |--------------------------------------------------------------------------
    */

    Route::post('/chat/send',        [ChatController::class, 'sendMessage']);
    Route::get('/chat/messages',     [ChatController::class, 'getUserMessages']);


    /*
    |--------------------------------------------------------------------------
    | Coupons
    |--------------------------------------------------------------------------
    */

    Route::post('/apply-coupon', [CouponController::class, 'applyCoupon']);
});


/*
|--------------------------------------------------------------------------
| Public Coupons
|--------------------------------------------------------------------------
*/

Route::get('/coupons',         [CouponController::class, 'getActiveCoupons']);
Route::get('/coupons/{code}',  [CouponController::class, 'getCoupon']);


/*
|--------------------------------------------------------------------------
| ADMIN APIs
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'admin'])
    ->prefix('admin')
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | Categories
        |--------------------------------------------------------------------------
        */

        Route::get('/categories',          [CategoryController::class, 'index']);
        Route::post('/categories',         [CategoryController::class, 'store']);
        Route::delete('/categories/{id}',  [CategoryController::class, 'destroy']);

        /*
        |--------------------------------------------------------------------------
        | Products
        |--------------------------------------------------------------------------
        */

        Route::post('/products',           [ManageproductController::class, 'store']);
        Route::post('/products/{id}',      [ManageproductController::class, 'update']);
        Route::delete('/products/{id}',    [ManageproductController::class, 'destroy']);

        /*
        |--------------------------------------------------------------------------
        | Product Variants
        |--------------------------------------------------------------------------
        */

        Route::get('/products/{productId}/variants',       [ManageproductController::class, 'variants']);
        Route::post('/products/{productId}/variants',      [ManageproductController::class, 'storeVariant']);
        Route::put('/product-variants/{variantId}',        [ManageproductController::class, 'updateVariant']);
        Route::delete('/product-variants/{variantId}',     [ManageproductController::class, 'destroyVariant']);


        /*
        |--------------------------------------------------------------------------
        | Users
        |--------------------------------------------------------------------------
        */

        Route::get('/users',        [AdminUserController::class, 'index']);
        Route::get('/users/count',  [AdminUserController::class, 'count']);


        /*
        |--------------------------------------------------------------------------
        | Chatbot Management
        |--------------------------------------------------------------------------
        */

        Route::get('/chatbot',         [AdminChatbotController::class, 'index']);
        Route::post('/chatbot',        [AdminChatbotController::class, 'store']);
        Route::put('/chatbot/{id}',    [AdminChatbotController::class, 'update']);
        Route::delete('/chatbot/{id}', [AdminChatbotController::class, 'destroy']);


        /*
        |--------------------------------------------------------------------------
        | Admin Orders
        |--------------------------------------------------------------------------
        */

        Route::get('/orders',              [AdminOrderController::class, 'adminOrders']);
        Route::get('/orders/{id}',         [AdminOrderController::class, 'adminShow']);
        Route::put('/orders/{id}/status',  [AdminOrderController::class, 'updateStatus']);


        /*
        |--------------------------------------------------------------------------
        | DELHIVERY — Admin
        |--------------------------------------------------------------------------
        | All routes require admin auth. Manual trigger from admin panel.
        */

        Route::prefix('delhivery')->group(function () {

            // Environment info (staging vs live)
            Route::get('/environment', [AdminDelhiveryController::class, 'environment']);
            
            // Calculate Delhivery charge for an order
            Route::get(
                '/orders/{orderId}/calculate-cost',
                [AdminDelhiveryController::class, 'calculateCost']
            );

            // Create shipment for an order
            Route::post(
                '/orders/{orderId}/create-shipment',
                [AdminDelhiveryController::class, 'createShipment']
            );

            // Track shipment
            Route::get(
                '/orders/{orderId}/track',
                [AdminDelhiveryController::class, 'trackShipment']
            );

            // Cancel shipment
            Route::post(
                '/orders/{orderId}/cancel',
                [AdminDelhiveryController::class, 'cancelShipment']
            );

            // Get label URL
            Route::get(
                '/orders/{orderId}/label',
                [AdminDelhiveryController::class, 'getLabel']
            );

            // Schedule pickup (date + time optional)
            Route::post(
                '/schedule-pickup',
                [AdminDelhiveryController::class, 'schedulePickup']
            );
        });


        /*
        |--------------------------------------------------------------------------
        | Coupons Management
        |--------------------------------------------------------------------------
        */

        Route::get('/coupons',         [CouponController::class, 'index']);
        Route::post('/coupons',        [CouponController::class, 'store']);
        Route::put('/coupons/{id}',    [CouponController::class, 'update']);
        Route::delete('/coupons/{id}', [CouponController::class, 'destroy']);


        /*
        |--------------------------------------------------------------------------
        | Dashboard
        |--------------------------------------------------------------------------
        */

        Route::get('/dashboard', [DashboardController::class, 'index']);


        /*
        |--------------------------------------------------------------------------
        | Settings
        |--------------------------------------------------------------------------
        */

        Route::put('/set-settings', [SettingController::class, 'update']);
    });


/*
|--------------------------------------------------------------------------
| Chatbot - Public
|--------------------------------------------------------------------------
*/

Route::get('/chat/questions',   [ChatbotController::class, 'questions']);
Route::get('/chat/answer/{id}', [ChatbotController::class, 'answer']);


/*
|--------------------------------------------------------------------------
| Admin Chat (kept as-is for now)
|--------------------------------------------------------------------------
*/

Route::get('/admin/chat/messages',     [ChatController::class, 'getAllMessages']);
Route::post('/admin/chat/reply/{id}',  [ChatController::class, 'replyMessage']);


/*
|--------------------------------------------------------------------------
| Airpay
|--------------------------------------------------------------------------
*/

Route::post('/generateQR',     [AirpayController::class, 'generateQR']);
Route::any('/checkstatus',     [AirpayStatusController::class, 'checkStatus']);
Route::post('/airpayipn',      [AirpayCallbackController::class, 'AirpayIpn']);
Route::post('/airpaycallback', [AirpayCallbackController::class, 'Airpaycallback']);

/*
|--------------------------------------------------------------------------
| Phonepay
|--------------------------------------------------------------------------
*/

//---PHONEPE PAYIN (Vandor payment)
 //PhonePe Payment
Route::middleware(['auth:sanctum'])->group(function () {
    Route::post('/phonepe/initiate', [PhonePeController::class, 'initiatePayment']);
});
 //PhonePe Status
Route::get('/phonepe/status/{merchantOrderId}', [PhonePeController::class, 'paymentStatus']
);
 //callback
Route::get('/phonepe/callback', [PhonePeController::class, 'callback'])
    ->name('phonepe.callback');
 //webhook
Route::get('/phonepe/webhook', [PhonePeController::class, 'webhook'])
    ->name('phonepe.webhook');

/*
|--------------------------------------------------------------------------
| Blogs
|--------------------------------------------------------------------------
*/

Route::get('/blogview',             [BlogController::class, 'index']);
Route::post('/blogadd',             [BlogController::class, 'store']);
Route::get('/blogviewsingle/{id}',  [BlogController::class, 'show']);
Route::post('/blogupdate/{id}',     [BlogController::class, 'update']);
Route::delete('/blogdelete/{id}',   [BlogController::class, 'destroy']);