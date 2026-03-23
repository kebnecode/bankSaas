<?php

namespace App\Http\Controllers\Banking;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $accounts = $user->accounts()->with(['transactions' => function($query) {
            $query->latest()->limit(5);
        }])->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'accounts' => $accounts,
                'total_balance' => $accounts->sum('balance'),
                'total_available_balance' => $accounts->sum('available_balance'),
            ]
        ]);
    }

    public function show(Request $request, $id)
    {
        $user = $request->user();
        $account = $user->accounts()->with(['transactions' => function($query) use ($request) {
            $query->latest()
                  ->when($request->type, function($query, $type) {
                      $query->where('type', $type);
                  })
                  ->when($request->category, function($query, $category) {
                      $query->where('category', $category);
                  })
                  ->when($request->status, function($query, $status) {
                      $query->where('status', $status);
                  })
                  ->when($request->date_from, function($query, $dateFrom) {
                      $query->whereDate('created_at', '>=', $dateFrom);
                  })
                  ->when($request->date_to, function($query, $dateTo) {
                      $query->whereDate('created_at', '<=', $dateTo);
                  })
                  ->paginate($request->per_page ?? 20);
        }])->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => [
                'account' => $account,
            ]
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'account_name' => 'required|string|max:255',
            'account_type' => 'required|in:savings,current,fixed_deposit,business,joint',
            'currency' => 'required|in:USD,EUR,GBP,NGN,GHS,KES,ZAR',
            'initial_deposit' => 'nullable|numeric|min:0|max:10000000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();

        // Check if user has reached account limit
        if ($user->accounts()->count() >= 10) {
            return response()->json([
                'status' => 'error',
                'message' => 'You have reached the maximum number of accounts allowed'
            ], 400);
        }

        try {
            DB::beginTransaction();

            $account = $user->accounts()->create([
                'account_number' => $user->generateAccountNumber(),
                'account_name' => $request->account_name,
                'account_type' => $request->account_type,
                'currency' => $request->currency,
                'balance' => $request->initial_deposit ?? 0,
                'available_balance' => $request->initial_deposit ?? 0,
                'status' => 'active',
            ]);

            // Create initial deposit transaction if provided
            if ($request->filled('initial_deposit') && $request->initial_deposit > 0) {
                Transaction::create([
                    'transaction_reference' => 'DEP' . strtoupper(Str::random(10)),
                    'to_account_id' => $account->id,
                    'user_id' => $user->id,
                    'type' => 'deposit',
                    'category' => 'other',
                    'amount' => $request->initial_deposit,
                    'currency' => $request->currency,
                    'description' => 'Initial deposit',
                    'status' => 'completed',
                    'completed_at' => now(),
                ]);
            }

            DB::commit();

            // Log account creation
            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'account_created',
                'resource_type' => 'account',
                'resource_id' => $account->id,
                'description' => "Created {$request->account_type} account",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'risk_level' => 'low',
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Account created successfully',
                'data' => [
                    'account' => $account,
                ]
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to create account',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'account_name' => 'sometimes|string|max:255',
            'daily_transaction_limit' => 'sometimes|numeric|min:0|max:10000000',
            'monthly_transaction_limit' => 'sometimes|numeric|min:0|max:100000000',
            'daily_withdrawal_limit' => 'sometimes|numeric|min:0|max:5000000',
            'monthly_withdrawal_limit' => 'sometimes|numeric|min:0|max:50000000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();
        $account = $user->accounts()->findOrFail($id);

        try {
            $account->update($request->only([
                'account_name',
                'daily_transaction_limit',
                'monthly_transaction_limit',
                'daily_withdrawal_limit',
                'monthly_withdrawal_limit',
            ]));

            return response()->json([
                'status' => 'success',
                'message' => 'Account updated successfully',
                'data' => [
                    'account' => $account,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update account',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function statement(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
            'format' => 'sometimes|in:json,pdf,excel',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();
        $account = $user->accounts()->findOrFail($id);

        $transactions = $account->transactions()
            ->whereBetween('created_at', [$request->date_from, $request->date_to])
            ->where('status', 'completed')
            ->orderBy('created_at', 'desc')
            ->get();

        $statement = [
            'account' => $account,
            'period' => [
                'from' => $request->date_from,
                'to' => $request->date_to,
            ],
            'opening_balance' => $account->balance,
            'transactions' => $transactions,
            'total_credits' => $transactions->where('type', 'credit')->sum('amount'),
            'total_debits' => $transactions->where('type', 'debit')->sum('amount'),
            'closing_balance' => $account->balance,
        ];

        if ($request->format === 'pdf') {
            // Generate PDF statement
            $pdf = \PDF::loadView('statements.account', $statement);
            return $pdf->download("account_statement_{$id}_" . now()->format('Y-m-d') . '.pdf');
        } elseif ($request->format === 'excel') {
            // Generate Excel statement
            return \Excel::download(new \App\Exports\AccountStatementExport($statement), "account_statement_{$id}_" . now()->format('Y-m-d') . '.xlsx');
        }

        return response()->json([
            'status' => 'success',
            'data' => $statement
        ]);
    }

    public function balance(Request $request, $id)
    {
        $user = $request->user();
        $account = $user->accounts()->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => [
                'account_id' => $account->id,
                'account_number' => $account->account_number,
                'balance' => $account->balance,
                'available_balance' => $account->available_balance,
                'frozen_balance' => $account->frozen_balance,
                'currency' => $account->currency,
                'currency_symbol' => $account->currency_symbol,
                'last_transaction_at' => $account->last_transaction_at,
            ]
        ]);
    }

    public function freeze(Request $request, $id)
    {
        $user = $request->user();
        $account = $user->accounts()->findOrFail($id);

        if ($account->status === 'frozen') {
            return response()->json([
                'status' => 'error',
                'message' => 'Account is already frozen'
            ], 400);
        }

        $account->update(['status' => 'frozen']);

        // Log account freeze
        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'account_frozen',
            'resource_type' => 'account',
            'resource_id' => $account->id,
            'description' => "Account {$account->account_number} frozen",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'risk_level' => 'medium',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Account frozen successfully'
        ]);
    }

    public function unfreeze(Request $request, $id)
    {
        $user = $request->user();
        $account = $user->accounts()->findOrFail($id);

        if ($account->status !== 'frozen') {
            return response()->json([
                'status' => 'error',
                'message' => 'Account is not frozen'
            ], 400);
        }

        $account->update(['status' => 'active']);

        // Log account unfreeze
        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'account_unfrozen',
            'resource_type' => 'account',
            'resource_id' => $account->id,
            'description' => "Account {$account->account_number} unfrozen",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'risk_level' => 'medium',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Account unfrozen successfully'
        ]);
    }

    public function close(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();
        $account = $user->accounts()->findOrFail($id);

        if ($account->balance > 0) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot close account with positive balance. Please withdraw all funds first.'
            ], 400);
        }

        if ($account->status === 'closed') {
            return response()->json([
                'status' => 'error',
                'message' => 'Account is already closed'
            ], 400);
        }

        $account->update(['status' => 'closed']);

        // Log account closure
        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'account_closed',
            'resource_type' => 'account',
            'resource_id' => $account->id,
            'description' => "Account {$account->account_number} closed. Reason: {$request->reason}",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'risk_level' => 'medium',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Account closed successfully'
        ]);
    }
}
