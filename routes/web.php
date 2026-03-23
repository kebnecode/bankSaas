<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Banking\AccountController;
use App\Http\Controllers\Banking\TransactionController;
use App\Http\Controllers\Banking\CardController;
use App\Http\Controllers\Banking\BeneficiaryController;
use App\Http\Controllers\Banking\PaymentLinkController;
use App\Http\Controllers\Banking\InvoiceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\LandingController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

// Landing page
Route::get('/', [LandingController::class, 'index'])->name('landing');

// Authentication routes
Route::middleware('guest')->group(function () {
    Route::get('/login', function () {
        return view('auth.login');
    })->name('login');
    
    Route::get('/register', function () {
        return view('auth.register');
    })->name('register');
    
    Route::get('/forgot-password', function () {
        return view('auth.forgot-password');
    })->name('password.request');
    
    Route::get('/reset-password/{token}', function ($token) {
        return view('auth.reset-password', ['token' => $token]);
    })->name('password.reset');
});

// Protected routes
Route::middleware(['auth', 'verified'])->group(function () {
    
    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    
    // Accounts
    Route::prefix('accounts')->group(function () {
        Route::get('/', [AccountController::class, 'index'])->name('accounts');
        Route::get('/create', [AccountController::class, 'create'])->name('accounts.create');
        Route::get('/{id}', [AccountController::class, 'show'])->name('accounts.show');
        Route::get('/{id}/statement', [AccountController::class, 'statement'])->name('accounts.statement');
        Route::get('/{id}/transfer', [TransactionController::class, 'createTransfer'])->name('accounts.transfer');
    });
    
    // Transactions
    Route::prefix('transactions')->group(function () {
        Route::get('/', [TransactionController::class, 'index'])->name('transactions');
        Route::get('/{id}', [TransactionController::class, 'show'])->name('transactions.show');
        Route::get('/transfer', [TransactionController::class, 'createTransfer'])->name('transactions.transfer');
        Route::get('/deposit', [TransactionController::class, 'createDeposit'])->name('transactions.deposit');
        Route::get('/withdraw', [TransactionController::class, 'createWithdrawal'])->name('transactions.withdraw');
    });
    
    // Cards
    Route::prefix('cards')->group(function () {
        Route::get('/', [CardController::class, 'index'])->name('cards');
        Route::get('/create', [CardController::class, 'create'])->name('cards.create');
        Route::get('/{id}', [CardController::class, 'show'])->name('cards.show');
        Route::get('/{id}/settings', [CardController::class, 'settings'])->name('cards.settings');
    });
    
    // Beneficiaries
    Route::prefix('beneficiaries')->group(function () {
        Route::get('/', [BeneficiaryController::class, 'index'])->name('beneficiaries');
        Route::get('/create', [BeneficiaryController::class, 'create'])->name('beneficiaries.create');
        Route::get('/{id}/edit', [BeneficiaryController::class, 'edit'])->name('beneficiaries.edit');
    });
    
    // Payment Links
    Route::prefix('payment-links')->group(function () {
        Route::get('/', [PaymentLinkController::class, 'index'])->name('payment-links');
        Route::get('/create', [PaymentLinkController::class, 'create'])->name('payment-links.create');
        Route::get('/{id}', [PaymentLinkController::class, 'show'])->name('payment-links.show');
        Route::get('/{id}/analytics', [PaymentLinkController::class, 'analytics'])->name('payment-links.analytics');
    });
    
    // Invoices
    Route::prefix('invoices')->group(function () {
        Route::get('/', [InvoiceController::class, 'index'])->name('invoices');
        Route::get('/create', [InvoiceController::class, 'create'])->name('invoices.create');
        Route::get('/{id}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('/{id}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit');
    });
    
    // Profile
    Route::prefix('profile')->group(function () {
        Route::get('/', function () {
            return view('profile.index');
        })->name('profile');
        
        Route::get('/security', function () {
            return view('profile.security');
        })->name('profile.security');
        
        Route::get('/notifications', function () {
            return view('profile.notifications');
        })->name('profile.notifications');
        
        Route::get('/kyc', function () {
            return view('profile.kyc');
        })->name('profile.kyc');
    });
    
    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');
    
    // Settings
    Route::prefix('settings')->group(function () {
        Route::get('/', function () {
            return view('settings.index');
        })->name('settings');
        
        Route::get('/preferences', function () {
            return view('settings.preferences');
        })->name('settings.preferences');
        
        Route::get('/security', function () {
            return view('settings.security');
        })->name('settings.security');
    });
});

// Public payment link route
Route::get('/pay/{linkReference}', [PaymentLinkController::class, 'showPublic'])->name('payment.public');

// Admin routes (protected by admin middleware)
Route::middleware(['auth', 'admin'])->prefix('admin')->group(function () {
    Route::get('/', function () {
        return view('admin.dashboard');
    })->name('admin.dashboard');
    
    Route::prefix('users')->group(function () {
        Route::get('/', function () {
            return view('admin.users.index');
        })->name('admin.users');
        
        Route::get('/{id}', function ($id) {
            return view('admin.users.show', ['userId' => $id]);
        })->name('admin.users.show');
    });
    
    Route::prefix('transactions')->group(function () {
        Route::get('/', function () {
            return view('admin.transactions.index');
        })->name('admin.transactions');
        
        Route::get('/{id}', function ($id) {
            return view('admin.transactions.show', ['transactionId' => $id]);
        })->name('admin.transactions.show');
    });
    
    Route::prefix('accounts')->group(function () {
        Route::get('/', function () {
            return view('admin.accounts.index');
        })->name('admin.accounts');
        
        Route::get('/{id}', function ($id) {
            return view('admin.accounts.show', ['accountId' => $id]);
        })->name('admin.accounts.show');
    });
    
    Route::prefix('reports')->group(function () {
        Route::get('/', function () {
            return view('admin.reports.index');
        })->name('admin.reports');
        
        Route::get('/transactions', function () {
            return view('admin.reports.transactions');
        })->name('admin.reports.transactions');
        
        Route::get('/users', function () {
            return view('admin.reports.users');
        })->name('admin.reports.users');
        
        Route::get('/financial', function () {
            return view('admin.reports.financial');
        })->name('admin.reports.financial');
    });
    
    Route::prefix('settings')->group(function () {
        Route::get('/', function () {
            return view('admin.settings.index');
        })->name('admin.settings');
        
        Route::get('/system', function () {
            return view('admin.settings.system');
        })->name('admin.settings.system');
        
        Route::get('/security', function () {
            return view('admin.settings.security');
        })->name('admin.settings.security');
    });
});

// Health check route
Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'timestamp' => now()->toISOString(),
        'version' => config('app.version', '1.0.0'),
    ]);
});

// Fallback route
Route::fallback(function () {
    return view('errors.404');
});
