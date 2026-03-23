<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\Card;
use App\Models\Beneficiary;
use App\Models\PaymentLink;
use App\Models\Invoice;
use App\Models\Notification;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        
        // Get user's accounts with balances
        $accounts = $user->accounts()->withCount([
            'transactions as today_transactions' => function($query) {
                $query->whereDate('created_at', today());
            }
        ])->get();

        $totalBalance = $accounts->sum('balance');
        $availableBalance = $accounts->sum('available_balance');

        // Calculate monthly income and expenses
        $monthlyTransactions = $user->transactions()
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->where('status', 'completed')
            ->get();

        $monthlyIncome = $monthlyTransactions->where('type', 'credit')->sum('amount');
        $monthlyExpenses = $monthlyTransactions->where('type', 'debit')->sum('amount');

        // Get recent transactions
        $recentTransactions = $user->transactions()
            ->with(['fromAccount', 'toAccount'])
            ->where('status', 'completed')
            ->latest()
            ->limit(10)
            ->get()
            ->map(function($transaction) {
                return [
                    'id' => $transaction->id,
                    'description' => $transaction->description,
                    'amount' => $transaction->amount,
                    'type' => $transaction->type,
                    'category' => $transaction->category_label,
                    'status' => $transaction->status_label,
                    'date' => $transaction->created_at->format('M d, Y'),
                    'currency_symbol' => $transaction->currency_symbol,
                ];
            });

        // Get account statistics
        $accountStats = [
            'total_accounts' => $accounts->count(),
            'active_accounts' => $accounts->where('status', 'active')->count(),
            'frozen_accounts' => $accounts->where('status', 'frozen')->count(),
        ];

        // Get card statistics
        $cardStats = [
            'total_cards' => $user->cards()->count(),
            'active_cards' => $user->cards()->where('status', 'active')->count(),
            'virtual_cards' => $user->cards()->where('is_virtual', true)->count(),
        ];

        // Get payment links statistics
        $paymentLinkStats = [
            'total_links' => $user->paymentLinks()->count(),
            'active_links' => $user->paymentLinks()->where('status', 'active')->count(),
            'total_received' => $user->paymentLinks()->sum('total_amount_received'),
        ];

        // Get invoice statistics
        $invoiceStats = [
            'total_invoices' => $user->invoices()->count(),
            'paid_invoices' => $user->invoices()->where('status', 'paid')->count(),
            'pending_invoices' => $user->invoices()->where('status', 'sent')->sum('balance_due'),
        ];

        // Get transaction trends for the last 6 months
        $transactionTrends = $this->getTransactionTrends($user);

        // Get top spending categories
        $topCategories = $this->getTopSpendingCategories($user);

        // Get unread notifications count
        $unreadNotifications = $user->notifications()->where('status', '!=', 'read')->count();

        // Get recent notifications
        $recentNotifications = $user->notifications()
            ->where('status', '!=', 'read')
            ->latest()
            ->limit(5)
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'user' => [
                    'name' => $user->full_name,
                    'email' => $user->email,
                    'avatar_url' => $user->avatar_url,
                    'kyc_status' => $user->kyc_status,
                    'is_verified' => $user->isKycVerified(),
                ],
                'accounts' => [
                    'total_balance' => $totalBalance,
                    'available_balance' => $availableBalance,
                    'accounts' => $accounts->map(function($account) {
                        return [
                            'id' => $account->id,
                            'account_number' => $account->account_number,
                            'account_name' => $account->account_name,
                            'account_type' => $account->account_type_label,
                            'balance' => $account->balance,
                            'available_balance' => $account->available_balance,
                            'currency' => $account->currency,
                            'currency_symbol' => $account->currency_symbol,
                            'status' => $account->status,
                            'today_transactions' => $account->today_transactions,
                        ];
                    }),
                    'stats' => $accountStats,
                ],
                'cards' => $cardStats,
                'payment_links' => $paymentLinkStats,
                'invoices' => $invoiceStats,
                'transactions' => [
                    'recent' => $recentTransactions,
                    'monthly_income' => $monthlyIncome,
                    'monthly_expenses' => $monthlyExpenses,
                    'trends' => $transactionTrends,
                    'top_categories' => $topCategories,
                ],
                'notifications' => [
                    'unread_count' => $unreadNotifications,
                    'recent' => $recentNotifications->map(function($notification) {
                        return [
                            'id' => $notification->id,
                            'type' => $notification->type,
                            'title' => $notification->title,
                            'message' => $notification->message,
                            'created_at' => $notification->created_at->diffForHumans(),
                        ];
                    }),
                ],
                'quick_stats' => [
                    'beneficiaries_count' => $user->beneficiaries()->count(),
                    'pending_transactions' => $user->transactions()->where('status', 'pending')->count(),
                    'failed_transactions_today' => $user->transactions()
                        ->where('status', 'failed')
                        ->whereDate('created_at', today())
                        ->count(),
                ],
            ]
        ]);
    }

    private function getTransactionTrends(User $user): array
    {
        $trends = [];
        
        for ($i = 5; $i >= 0; $i--) {
            $date = Carbon::now()->subMonths($i);
            $month = $date->format('Y-m');
            
            $transactions = $user->transactions()
                ->whereYear('created_at', $date->year)
                ->whereMonth('created_at', $date->month)
                ->where('status', 'completed')
                ->get();

            $trends[] = [
                'month' => $date->format('M'),
                'year_month' => $month,
                'income' => $transactions->where('type', 'credit')->sum('amount'),
                'expenses' => $transactions->where('type', 'debit')->sum('amount'),
                'transactions_count' => $transactions->count(),
            ];
        }

        return $trends;
    }

    private function getTopSpendingCategories(User $user): array
    {
        return $user->transactions()
            ->where('type', 'debit')
            ->where('status', 'completed')
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->selectRaw('category, SUM(amount) as total, COUNT(*) as count')
            ->groupBy('category')
            ->orderBy('total', 'desc')
            ->limit(5)
            ->get()
            ->map(function($category) {
                return [
                    'category' => $category->category,
                    'category_label' => $this->getCategoryLabel($category->category),
                    'total' => $category->total,
                    'count' => $category->count,
                ];
            })
            ->toArray();
    }

    private function getCategoryLabel(string $category): string
    {
        $categories = [
            'transfer' => 'Transfer',
            'payment' => 'Payment',
            'salary' => 'Salary',
            'investment' => 'Investment',
            'loan' => 'Loan',
            'bill_payment' => 'Bill Payment',
            'subscription' => 'Subscription',
            'shopping' => 'Shopping',
            'food' => 'Food & Dining',
            'transport' => 'Transportation',
            'entertainment' => 'Entertainment',
            'healthcare' => 'Healthcare',
            'education' => 'Education',
            'other' => 'Other',
        ];

        return $categories[$category] ?? $category;
    }

    public function stats(Request $request)
    {
        $user = $request->user();
        $period = $request->get('period', 'month'); // week, month, quarter, year

        $startDate = match($period) {
            'week' => now()->subWeek(),
            'month' => now()->subMonth(),
            'quarter' => now()->subQuarter(),
            'year' => now()->subYear(),
            default => now()->subMonth(),
        };

        $transactions = $user->transactions()
            ->where('created_at', '>=', $startDate)
            ->where('status', 'completed')
            ->get();

        $stats = [
            'period' => $period,
            'total_transactions' => $transactions->count(),
            'total_income' => $transactions->where('type', 'credit')->sum('amount'),
            'total_expenses' => $transactions->where('type', 'debit')->sum('amount'),
            'net_income' => $transactions->where('type', 'credit')->sum('amount') - 
                           $transactions->where('type', 'debit')->sum('amount'),
            'average_transaction' => $transactions->count() > 0 ? $transactions->avg('amount') : 0,
            'largest_transaction' => $transactions->max('amount') ?? 0,
            'smallest_transaction' => $transactions->min('amount') ?? 0,
        ];

        return response()->json([
            'status' => 'success',
            'data' => $stats,
        ]);
    }

    public function activity(Request $request)
    {
        $user = $request->user();
        
        $activities = $user->auditLogs()
            ->with(['user' => function($query) {
                $query->select('id', 'first_name', 'last_name', 'email');
            }])
            ->latest()
            ->limit(20)
            ->get()
            ->map(function($log) {
                return [
                    'id' => $log->id,
                    'action' => $log->action,
                    'description' => $log->description,
                    'resource_type' => $log->resource_type,
                    'ip_address' => $log->ip_address,
                    'created_at' => $log->created_at->diffForHumans(),
                    'risk_level' => $log->risk_level,
                ];
            });

        return response()->json([
            'status' => 'success',
            'data' => [
                'activities' => $activities,
            ]
        ]);
    }
}
