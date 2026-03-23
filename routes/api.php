<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Banking\AccountController;
use App\Http\Controllers\Banking\TransactionController;
use App\Http\Controllers\Banking\CardController;
use App\Http\Controllers\Banking\BeneficiaryController;
use App\Http\Controllers\Banking\PaymentLinkController;
use App\Http\Controllers\Banking\InvoiceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\DashboardController;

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

// Public routes
Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
    Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('reset-password', [AuthController::class, 'resetPassword']);
    Route::post('verify-2fa', [AuthController::class, 'verifyTwoFactor']);
});

// Protected routes
Route::middleware('auth:sanctum')->group(function () {
    
    // Auth routes
    Route::prefix('auth')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('logout-all', [AuthController::class, 'logoutAll']);
        Route::post('refresh', [AuthController::class, 'refresh']);
        Route::post('change-password', [AuthController::class, 'changePassword']);
    });

    // Dashboard
    Route::get('dashboard', [DashboardController::class, 'index']);

    // Accounts
    Route::apiResource('accounts', AccountController::class);
    Route::prefix('accounts/{id}')->group(function () {
        Route::get('balance', [AccountController::class, 'balance']);
        Route::get('statement', [AccountController::class, 'statement']);
        Route::post('freeze', [AccountController::class, 'freeze']);
        Route::post('unfreeze', [AccountController::class, 'unfreeze']);
        Route::post('close', [AccountController::class, 'close']);
    });

    // Transactions
    Route::apiResource('transactions', TransactionController::class)->only(['index', 'show']);
    Route::prefix('transactions')->group(function () {
        Route::post('transfer', [TransactionController::class, 'transfer']);
        Route::post('external-transfer', [TransactionController::class, 'externalTransfer']);
        Route::post('deposit', [TransactionController::class, 'deposit']);
        Route::post('withdraw', [TransactionController::class, 'withdraw']);
    });
    Route::prefix('transactions/{id}')->group(function () {
        Route::post('reverse', [TransactionController::class, 'reverse']);
        Route::get('receipt', [TransactionController::class, 'receipt']);
    });

    // Cards
    Route::apiResource('cards', CardController::class);
    Route::prefix('cards/{id}')->group(function () {
        Route::post('block', [CardController::class, 'block']);
        Route::post('unblock', [CardController::class, 'unblock']);
        Route::post('set-pin', [CardController::class, 'setPin']);
        Route::post('set-default', [CardController::class, 'setDefault']);
        Route::get('spending', [CardController::class, 'spending']);
        Route::get('transactions', [CardController::class, 'transactions']);
    });

    // Beneficiaries
    Route::apiResource('beneficiaries', BeneficiaryController::class);
    Route::post('beneficiaries/{id}/favorite', [BeneficiaryController::class, 'toggleFavorite']);

    // Payment Links
    Route::apiResource('payment-links', PaymentLinkController::class);
    Route::get('payment-links/{id}/analytics', [PaymentLinkController::class, 'analytics']);
    Route::post('payment-links/{id}/deactivate', [PaymentLinkController::class, 'deactivate']);

    // Invoices
    Route::apiResource('invoices', InvoiceController::class);
    Route::prefix('invoices/{id}')->group(function () {
        Route::post('send', [InvoiceController::class, 'send']);
        Route::post('mark-paid', [InvoiceController::class, 'markPaid']);
        Route::get('pdf', [InvoiceController::class, 'pdf']);
    });

    // Notifications
    Route::apiResource('notifications', NotificationController::class)->only(['index', 'show']);
    Route::prefix('notifications')->group(function () {
        Route::post('mark-all-read', [NotificationController::class, 'markAllRead']);
        Route::post('{id}/read', [NotificationController::class, 'markRead']);
        Route::post('{id}/unread', [NotificationController::class, 'markUnread']);
        Route::delete('{id}', [NotificationController::class, 'delete']);
        Route::get('settings', [NotificationController::class, 'settings']);
        Route::post('settings', [NotificationController::class, 'updateSettings']);
    });

    // Profile
    Route::prefix('profile')->group(function () {
        Route::get('/', [AuthController::class, 'me']);
        Route::post('/', [AuthController::class, 'updateProfile']);
        Route::post('upload-avatar', [AuthController::class, 'uploadAvatar']);
        Route::post('verify-identity', [AuthController::class, 'verifyIdentity']);
        Route::post('enable-2fa', [AuthController::class, 'enable2FA']);
        Route::post('disable-2fa', [AuthController::class, 'disable2FA']);
    });

    // Settings
    Route::prefix('settings')->group(function () {
        Route::get('/', [AuthController::class, 'getSettings']);
        Route::post('/', [AuthController::class, 'updateSettings']);
        Route::post('preferences', [AuthController::class, 'updatePreferences']);
        Route::post('security', [AuthController::class, 'updateSecuritySettings']);
    });

    // Reports
    Route::prefix('reports')->group(function () {
        Route::get('transactions', [TransactionController::class, 'report']);
        Route::get('accounts', [AccountController::class, 'report']);
        Route::get('tax', [TransactionController::class, 'taxReport']);
    });
});

// Webhook routes
Route::prefix('webhooks')->group(function () {
    Route::post('stripe', [PaymentController::class, 'stripeWebhook']);
    Route::post('paystack', [PaymentController::class, 'paystackWebhook']);
    Route::post('flutterwave', [PaymentController::class, 'flutterwaveWebhook']);
});

// Public payment link route
Route::get('pay/{linkReference}', [PaymentLinkController::class, 'showPublic']);
Route::post('pay/{linkReference}/process', [PaymentLinkController::class, 'processPayment']);
