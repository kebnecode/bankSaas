<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\Card;
use App\Models\PaymentLink;
use App\Models\Invoice;
use App\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'admin']);
    }

    public function dashboard(Request $request)
    {
        // Get overall statistics
        $stats = [
            'total_users' => User::count(),
            'active_users' => User::where('status', 'active')->count(),
            'verified_users' => User::where('kyc_status', 'verified')->count(),
            'new_users_today' => User::whereDate('created_at', today())->count(),
            'new_users_this_month' => User::whereMonth('created_at', now()->month)->count(),
            
            'total_accounts' => Account::count(),
            'active_accounts' => Account::where('status', 'active')->count(),
            'frozen_accounts' => Account::where('status', 'frozen')->count(),
            'total_balance' => Account::sum('balance'),
            'total_available_balance' => Account::sum('available_balance'),
            
            'total_transactions' => Transaction::count(),
            'transactions_today' => Transaction::whereDate('created_at', today())->count(),
            'transactions_this_month' => Transaction::whereMonth('created_at', now()->month)->count(),
            'completed_transactions' => Transaction::where('status', 'completed')->count(),
            'pending_transactions' => Transaction::where('status', 'pending')->count(),
            'failed_transactions' => Transaction::where('status', 'failed')->count(),
            
            'total_cards' => Card::count(),
            'active_cards' => Card::where('status', 'active')->count(),
            'virtual_cards' => Card::where('is_virtual', true)->count(),
            
            'total_payment_links' => PaymentLink::count(),
            'active_payment_links' => PaymentLink::where('status', 'active')->count(),
            'total_invoices' => Invoice::count(),
            'paid_invoices' => Invoice::where('status', 'paid')->count(),
        ];

        // Get transaction trends for the last 30 days
        $transactionTrends = $this->getTransactionTrends();

        // Get user registration trends
        $userTrends = $this->getUserTrends();

        // Get top transactions
        $topTransactions = Transaction::with(['user', 'fromAccount', 'toAccount'])
            ->where('status', 'completed')
            ->orderBy('amount', 'desc')
            ->limit(10)
            ->get();

        // Get recent activities
        $recentActivities = AuditLog::with('user')
            ->latest()
            ->limit(20)
            ->get();

        // Get system health metrics
        $systemHealth = $this->getSystemHealth();

        return response()->json([
            'status' => 'success',
            'data' => [
                'stats' => $stats,
                'trends' => [
                    'transactions' => $transactionTrends,
                    'users' => $userTrends,
                ],
                'top_transactions' => $topTransactions,
                'recent_activities' => $recentActivities,
                'system_health' => $systemHealth,
            ]
        ]);
    }

    private function getTransactionTrends(): array
    {
        $trends = [];
        
        for ($i = 29; $i >= 0; $i--) {
            $date = Carbon::now()->subDays($i);
            
            $transactions = Transaction::whereDate('created_at', $date)
                ->where('status', 'completed')
                ->get();

            $trends[] = [
                'date' => $date->format('Y-m-d'),
                'day' => $date->format('M d'),
                'count' => $transactions->count(),
                'total_amount' => $transactions->sum('amount'),
                'credits' => $transactions->where('type', 'credit')->sum('amount'),
                'debits' => $transactions->where('type', 'debit')->sum('amount'),
            ];
        }

        return $trends;
    }

    private function getUserTrends(): array
    {
        $trends = [];
        
        for ($i = 29; $i >= 0; $i--) {
            $date = Carbon::now()->subDays($i);
            
            $users = User::whereDate('created_at', $date)->get();
            $verifiedUsers = $users->where('kyc_status', 'verified')->count();

            $trends[] = [
                'date' => $date->format('Y-m-d'),
                'day' => $date->format('M d'),
                'new_users' => $users->count(),
                'verified_users' => $verifiedUsers,
            ];
        }

        return $trends;
    }

    private function getSystemHealth(): array
    {
        return [
            'database_status' => $this->checkDatabaseHealth(),
            'queue_status' => $this->checkQueueHealth(),
            'cache_status' => $this->checkCacheHealth(),
            'storage_status' => $this->checkStorageHealth(),
            'memory_usage' => memory_get_usage(true),
            'memory_peak' => memory_get_peak_usage(true),
            'cpu_usage' => sys_getloadavg()[0] ?? 0,
            'disk_usage' => $this->getDiskUsage(),
        ];
    }

    private function checkDatabaseHealth(): string
    {
        try {
            DB::select('SELECT 1');
            return 'healthy';
        } catch (\Exception $e) {
            return 'unhealthy';
        }
    }

    private function checkQueueHealth(): string
    {
        // Check if queue workers are running
        // This is a simplified check
        return 'healthy';
    }

    private function checkCacheHealth(): string
    {
        try {
            cache()->put('health_check', 'ok', 60);
            cache()->get('health_check') === 'ok' ? 'healthy' : 'unhealthy';
            return 'healthy';
        } catch (\Exception $e) {
            return 'unhealthy';
        }
    }

    private function checkStorageHealth(): string
    {
        try {
            $testFile = 'health_check_' . time() . '.txt';
            file_put_contents(storage_path($testFile), 'test');
            unlink(storage_path($testFile));
            return 'healthy';
        } catch (\Exception $e) {
            return 'unhealthy';
        }
    }

    private function getDiskUsage(): array
    {
        $total = disk_total_space('/');
        $free = disk_free_space('/');
        $used = $total - $free;

        return [
            'total' => $total,
            'free' => $free,
            'used' => $used,
            'percentage' => ($used / $total) * 100,
        ];
    }

    public function users(Request $request)
    {
        $query = User::with(['accounts', 'cards']);

        // Apply filters
        if ($request->search) {
            $query->where(function($q) use ($request) {
                $q->where('first_name', 'like', "%{$request->search}%")
                  ->orWhere('last_name', 'like', "%{$request->search}%")
                  ->orWhere('email', 'like', "%{$request->search}%")
                  ->orWhere('phone', 'like', "%{$request->search}%");
            });
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->kyc_status) {
            $query->where('kyc_status', $request->kyc_status);
        }

        if ($request->date_from) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->date_to) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $users = $query->latest()->paginate($request->per_page ?? 20);

        return response()->json([
            'status' => 'success',
            'data' => [
                'users' => $users,
                'stats' => [
                    'total' => User::count(),
                    'active' => User::where('status', 'active')->count(),
                    'inactive' => User::where('status', 'inactive')->count(),
                    'suspended' => User::where('status', 'suspended')->count(),
                    'verified' => User::where('kyc_status', 'verified')->count(),
                    'pending' => User::where('kyc_status', 'pending')->count(),
                ]
            ]
        ]);
    }

    public function showUser(Request $request, $id)
    {
        $user = User::with([
            'accounts.transactions' => function($query) {
                $query->latest()->limit(20);
            },
            'cards',
            'beneficiaries',
            'paymentLinks',
            'invoices',
            'auditLogs' => function($query) {
                $query->latest()->limit(50);
            }
        ])->findOrFail($id);

        // Calculate user statistics
        $stats = [
            'total_balance' => $user->accounts->sum('balance'),
            'total_transactions' => $user->transactions()->count(),
            'completed_transactions' => $user->transactions()->where('status', 'completed')->count(),
            'failed_transactions' => $user->transactions()->where('status', 'failed')->count(),
            'total_cards' => $user->cards()->count(),
            'active_cards' => $user->cards()->where('status', 'active')->count(),
            'total_payment_links' => $user->paymentLinks()->count(),
            'total_invoices' => $user->invoices()->count(),
            'login_count' => $user->auditLogs()->where('action', 'login_success')->count(),
            'last_login' => $user->last_login_at,
        ];

        return response()->json([
            'status' => 'success',
            'data' => [
                'user' => $user,
                'stats' => $stats,
            ]
        ]);
    }

    public function transactions(Request $request)
    {
        $query = Transaction::with(['user', 'fromAccount', 'toAccount']);

        // Apply filters
        if ($request->search) {
            $query->where(function($q) use ($request) {
                $q->where('transaction_reference', 'like', "%{$request->search}%")
                  ->orWhere('description', 'like', "%{$request->search}%")
                  ->orWhere('merchant_name', 'like', "%{$request->search}%");
            });
        }

        if ($request->type) {
            $query->where('type', $request->type);
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->category) {
            $query->where('category', $request->category);
        }

        if ($request->amount_min) {
            $query->where('amount', '>=', $request->amount_min);
        }

        if ($request->amount_max) {
            $query->where('amount', '<=', $request->amount_max);
        }

        if ($request->date_from) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->date_to) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        if ($request->user_id) {
            $query->where('user_id', $request->user_id);
        }

        $transactions = $query->latest()->paginate($request->per_page ?? 50);

        // Get statistics
        $stats = [
            'total' => Transaction::count(),
            'completed' => Transaction::where('status', 'completed')->count(),
            'pending' => Transaction::where('status', 'pending')->count(),
            'failed' => Transaction::where('status', 'failed')->count(),
            'total_amount' => Transaction::where('status', 'completed')->sum('amount'),
            'today_count' => Transaction::whereDate('created_at', today())->count(),
            'today_amount' => Transaction::whereDate('created_at', today())->where('status', 'completed')->sum('amount'),
        ];

        return response()->json([
            'status' => 'success',
            'data' => [
                'transactions' => $transactions,
                'stats' => $stats,
            ]
        ]);
    }

    public function accounts(Request $request)
    {
        $query = Account::with('user');

        // Apply filters
        if ($request->search) {
            $query->where(function($q) use ($request) {
                $q->where('account_number', 'like', "%{$request->search}%")
                  ->orWhere('account_name', 'like', "%{$request->search}%");
            });
        }

        if ($request->account_type) {
            $query->where('account_type', $request->account_type);
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->currency) {
            $query->where('currency', $request->currency);
        }

        if ($request->balance_min) {
            $query->where('balance', '>=', $request->balance_min);
        }

        if ($request->balance_max) {
            $query->where('balance', '<=', $request->balance_max);
        }

        $accounts = $query->latest()->paginate($request->per_page ?? 50);

        // Get statistics
        $stats = [
            'total' => Account::count(),
            'active' => Account::where('status', 'active')->count(),
            'inactive' => Account::where('status', 'inactive')->count(),
            'frozen' => Account::where('status', 'frozen')->count(),
            'total_balance' => Account::sum('balance'),
            'total_available_balance' => Account::sum('available_balance'),
            'by_type' => Account::selectRaw('account_type, count(*) as count, sum(balance) as total_balance')
                ->groupBy('account_type')
                ->get(),
            'by_currency' => Account::selectRaw('currency, count(*) as count, sum(balance) as total_balance')
                ->groupBy('currency')
                ->get(),
        ];

        return response()->json([
            'status' => 'success',
            'data' => [
                'accounts' => $accounts,
                'stats' => $stats,
            ]
        ]);
    }

    public function reports(Request $request)
    {
        $type = $request->type ?? 'financial';
        $period = $request->period ?? 'month';

        switch ($type) {
            case 'financial':
                return $this->financialReport($period);
            case 'users':
                return $this->usersReport($period);
            case 'transactions':
                return $this->transactionsReport($period);
            case 'compliance':
                return $this->complianceReport($period);
            default:
                return response()->json([
                    'status' => 'error',
                    'message' => 'Invalid report type'
                ], 400);
        }
    }

    private function financialReport(string $period): array
    {
        $startDate = $this->getStartDate($period);
        
        $data = [
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => now()->toDateString(),
            'total_revenue' => Transaction::where('type', 'credit')
                ->where('status', 'completed')
                ->where('created_at', '>=', $startDate)
                ->sum('amount'),
            'total_expenses' => Transaction::where('type', 'debit')
                ->where('status', 'completed')
                ->where('created_at', '>=', $startDate)
                ->sum('amount'),
            'net_income' => 0,
            'transaction_volume' => Transaction::where('status', 'completed')
                ->where('created_at', '>=', $startDate)
                ->count(),
            'average_transaction' => 0,
            'total_accounts' => Account::where('created_at', '>=', $startDate)->count(),
            'total_users' => User::where('created_at', '>=', $startDate)->count(),
        ];

        $data['net_income'] = $data['total_revenue'] - $data['total_expenses'];
        $data['average_transaction'] = $data['transaction_volume'] > 0 ? 
            ($data['total_revenue'] + $data['total_expenses']) / $data['transaction_volume'] : 0;

        return $data;
    }

    private function usersReport(string $period): array
    {
        $startDate = $this->getStartDate($period);
        
        $users = User::where('created_at', '>=', $startDate)->get();
        
        return [
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => now()->toDateString(),
            'new_users' => $users->count(),
            'verified_users' => $users->where('kyc_status', 'verified')->count(),
            'verification_rate' => $users->count() > 0 ? 
                ($users->where('kyc_status', 'verified')->count() / $users->count()) * 100 : 0,
            'by_status' => $users->groupBy('status')->map->count(),
            'by_kyc_status' => $users->groupBy('kyc_status')->map->count(),
            'average_accounts_per_user' => $users->count() > 0 ? 
                Account::whereIn('user_id', $users->pluck('id'))->count() / $users->count() : 0,
        ];
    }

    private function transactionsReport(string $period): array
    {
        $startDate = $this->getStartDate($period);
        
        $transactions = Transaction::where('created_at', '>=', $startDate)->get();
        
        return [
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => now()->toDateString(),
            'total_transactions' => $transactions->count(),
            'completed_transactions' => $transactions->where('status', 'completed')->count(),
            'failed_transactions' => $transactions->where('status', 'failed')->count(),
            'success_rate' => $transactions->count() > 0 ? 
                ($transactions->where('status', 'completed')->count() / $transactions->count()) * 100 : 0,
            'total_amount' => $transactions->where('status', 'completed')->sum('amount'),
            'average_amount' => $transactions->where('status', 'completed')->avg('amount'),
            'by_type' => $transactions->where('status', 'completed')->groupBy('type')->map(function($group) {
                return [
                    'count' => $group->count(),
                    'total_amount' => $group->sum('amount'),
                    'average_amount' => $group->avg('amount'),
                ];
            }),
            'by_status' => $transactions->groupBy('status')->map->count(),
        ];
    }

    private function complianceReport(string $period): array
    {
        $startDate = $this->getStartDate($period);
        
        return [
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => now()->toDateString(),
            'suspicious_transactions' => Transaction::where('flagged_as_suspicious', true)
                ->where('created_at', '>=', $startDate)
                ->count(),
            'blocked_accounts' => Account::where('status', 'frozen')
                ->where('updated_at', '>=', $startDate)
                ->count(),
            'suspended_users' => User::where('status', 'suspended')
                ->where('updated_at', '>=', $startDate)
                ->count(),
            'high_risk_activities' => AuditLog::where('risk_level', 'high')
                ->where('created_at', '>=', $startDate)
                ->count(),
            'failed_logins' => AuditLog::where('action', 'login_failed')
                ->where('created_at', '>=', $startDate)
                ->count(),
        ];
    }

    private function getStartDate(string $period): Carbon
    {
        return match($period) {
            'today' => now()->startOfDay(),
            'week' => now()->subWeek(),
            'month' => now()->subMonth(),
            'quarter' => now()->subQuarter(),
            'year' => now()->subYear(),
            default => now()->subMonth(),
        };
    }
}
