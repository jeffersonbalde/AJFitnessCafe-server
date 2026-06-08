<?php

use App\Http\Controllers\Api\Admin\AdminCustomerController;
use App\Http\Controllers\Api\Admin\AdminCategoryController;
use App\Http\Controllers\Api\Admin\AdminAuditController;
use App\Http\Controllers\Api\Admin\AdminAnalyticsController;
use App\Http\Controllers\Api\Admin\AdminInventoryController;
use App\Http\Controllers\Api\Admin\AdminOpsController;
use App\Http\Controllers\Api\Admin\AdminPosController;
use App\Http\Controllers\Api\Admin\AdminPaymentController;
use App\Http\Controllers\Api\Admin\AdminSecurityController;
use App\Http\Controllers\Api\Admin\AdminSettingsController;
use App\Http\Controllers\Api\Admin\AdminOrderController;
use App\Http\Controllers\Api\Admin\AdminProductController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Catalog\CatalogController;
use App\Http\Controllers\Api\Maya\MayaCheckoutWebhookController;
use App\Http\Controllers\Api\MeOrderController;
use App\Http\Controllers\Api\Storefront\OrderController as StorefrontOrderController;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

RateLimiter::for('login', function (Request $request) {
    $email = (string) $request->input('email', '');
    $emailKey = $email !== '' ? strtolower(trim($email)) : 'unknown';

    $maxAttempts = (int) env('LOGIN_THROTTLE_MAX', 5);
    $decayMinutes = (int) env('LOGIN_THROTTLE_DECAY_MINUTES', 1);

    // Keyed by email + IP to avoid locking out all users sharing the same IP.
    return Limit::perMinute($maxAttempts, $decayMinutes)->by($emailKey.'|'.$request->ip());
});

Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:login');
Route::post('/auth/register', [AuthController::class, 'register'])
    ->middleware('throttle:login');
Route::post('/auth/google', [AuthController::class, 'google'])
    ->middleware('throttle:login');
Route::post('/auth/email/otp/send-guest', [AuthController::class, 'sendEmailOtpGuest'])
    ->middleware('throttle:6,1');
Route::post('/auth/email/otp/verify-guest', [AuthController::class, 'verifyEmailOtpGuest'])
    ->middleware('throttle:30,1');
Route::post('/auth/password/forgot', [AuthController::class, 'forgotPassword'])
    ->middleware('throttle:6,1');
Route::post('/auth/password/reset', [AuthController::class, 'resetPassword'])
    ->middleware('throttle:6,1');

Route::prefix('catalog')->middleware('throttle:60,1')->group(function (): void {
    Route::get('/categories', [CatalogController::class, 'categories']);
    Route::get('/products', [CatalogController::class, 'products']);
    Route::get('/products/{slug}', [CatalogController::class, 'product']);
});

Route::post('/orders', [StorefrontOrderController::class, 'store'])
    ->middleware(['auth:sanctum', 'verified', 'throttle:20,1']);
Route::get('/orders/{order_number}', [StorefrontOrderController::class, 'show'])
    ->middleware('throttle:60,1');

Route::get('/auth/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');

// Maya Checkout webhook (no auth required)
Route::post('/maya/webhooks/checkout', [MayaCheckoutWebhookController::class, 'handle']);

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/email/verification-status', [AuthController::class, 'verificationStatus']);
    Route::post('/auth/email/verification-notification', [AuthController::class, 'resendVerification'])
        ->middleware('throttle:6,1');
    Route::post('/auth/email/otp/send', [AuthController::class, 'sendEmailOtp'])
        ->middleware('throttle:6,1');
    Route::post('/auth/email/otp/verify', [AuthController::class, 'verifyEmailOtp'])
        ->middleware('throttle:30,1');

    Route::get('/me/orders', [MeOrderController::class, 'index']);
    Route::get('/me/orders/{order_number}', [MeOrderController::class, 'show']);

    Route::prefix('admin')->middleware('admin')->group(function (): void {
        Route::get('analytics/overview', [AdminAnalyticsController::class, 'overview'])->middleware('admin.permission:analytics.view');
        Route::get('audit-logs', [AdminAuditController::class, 'index'])->middleware('admin.permission:audit.view');
        Route::get('inventory/variants', [AdminInventoryController::class, 'variants'])->middleware('admin.permission:inventory.view');
        Route::get('inventory/alerts', [AdminInventoryController::class, 'alerts'])->middleware('admin.permission:inventory.view');
        Route::post('inventory/adjust', [AdminInventoryController::class, 'adjust'])->middleware('admin.permission:inventory.adjust');
        Route::post('inventory/stocktake', [AdminInventoryController::class, 'stocktake'])->middleware('admin.permission:inventory.adjust');
        Route::post('inventory/receive', [AdminInventoryController::class, 'receive'])->middleware('admin.permission:inventory.adjust');
        Route::post('inventory/expire-reservations', [AdminInventoryController::class, 'expireReservations'])->middleware('admin.permission:inventory.adjust');
        Route::post('pos/orders', [AdminPosController::class, 'createOrder'])->middleware('admin.permission:pos.use');
        Route::get('pos/orders/{order}', [AdminPosController::class, 'showOrder'])->middleware('admin.permission:pos.receipt.view');
        Route::post('pos/orders/{order}/mark-paid', [AdminPosController::class, 'markPaid'])->middleware('admin.permission:pos.use');
        Route::get('ops/board', [AdminOpsController::class, 'board'])->middleware('admin.permission:ops.board.view');
        Route::patch('ops/orders/{order}/dispatch', [AdminOpsController::class, 'assignDispatch'])->middleware('admin.permission:orders.update');
        Route::get('customers/export', [AdminCustomerController::class, 'exportCsv'])->middleware('admin.permission:customers.view');
        Route::get('customers', [AdminCustomerController::class, 'index'])->middleware('admin.permission:customers.view');
        Route::get('customers/{user}', [AdminCustomerController::class, 'show'])->middleware('admin.permission:customers.view');
        Route::patch('customers/{user}', [AdminCustomerController::class, 'update'])->middleware('admin.permission:customers.update');
        Route::post('customers/{user}/send-password-reset', [AdminCustomerController::class, 'sendPasswordReset'])->middleware('admin.permission:customers.update');
        Route::post('customers/{user}/set-temp-password', [AdminCustomerController::class, 'setTempPassword'])->middleware('admin.permission:customers.update');
        Route::get('payments/alerts', [AdminPaymentController::class, 'alerts'])->middleware('admin.permission:orders.view');
        Route::get('settings', [AdminSettingsController::class, 'index'])->middleware('admin.permission:settings.view');
        Route::patch('settings', [AdminSettingsController::class, 'update'])->middleware('admin.permission:settings.update');
        Route::get('security/sessions', [AdminSecurityController::class, 'sessions'])->middleware('admin.permission:security.sessions.view');
        Route::post('security/sessions/revoke-others', [AdminSecurityController::class, 'revokeOtherSessions'])->middleware('admin.permission:security.sessions.revoke');
        Route::delete('security/sessions/{tokenId}', [AdminSecurityController::class, 'revokeSession'])->middleware('admin.permission:security.sessions.revoke');
        Route::get('orders/export', [AdminOrderController::class, 'exportCsv'])->middleware('admin.permission:orders.export');
        Route::get('orders', [AdminOrderController::class, 'index'])->middleware('admin.permission:orders.view');
        Route::get('orders/{order}', [AdminOrderController::class, 'show'])->middleware('admin.permission:orders.view');
        Route::post('orders/{order}/assign-customer', [AdminOrderController::class, 'assignCustomer'])->middleware('admin.permission:customers.update');
        Route::post('orders/{order}/reconcile-payment', [AdminOrderController::class, 'reconcilePayment'])->middleware('admin.permission:orders.reconcile');
        Route::post('orders/{order}/refund', [AdminPaymentController::class, 'refund'])->middleware('admin.permission:orders.reconcile');
        Route::patch('orders/{order}', [AdminOrderController::class, 'update'])->middleware('admin.permission:orders.update');
        Route::apiResource('categories', AdminCategoryController::class)->middleware('admin.permission:catalog.manage');
        Route::apiResource('products', AdminProductController::class)->middleware('admin.permission:catalog.manage');
    });
});
