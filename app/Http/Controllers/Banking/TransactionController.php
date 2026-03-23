<?php

namespace App\Http\Controllers\Banking;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\Account;
use App\Models\Beneficiary;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TransactionController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        
        $transactions = $user->transactions()
            ->with(['fromAccount', 'toAccount'])
            ->when($request->type, function($query, $type) {
                $query->where('type', $type);
            })
            ->when($request->category, function($query, $category) {
                $query->where('category', $category);
            })
            ->when($request->status, function($query, $status) {
                $query->where('status', $status);
            })
            ->when($request->account_id, function($query, $accountId) {
                $query->where(function($q) use ($accountId) {
                    $q->where('from_account_id', $accountId)
                      ->orWhere('to_account_id', $accountId);
                });
            })
            ->when($request->date_from, function($query, $dateFrom) {
                $query->whereDate('created_at', '>=', $dateFrom);
            })
            ->when($request->date_to, function($query, $dateTo) {
                $query->whereDate('created_at', '<=', $dateTo);
            })
            ->when($request->search, function($query, $search) {
                $query->where(function($q) use ($search) {
                    $q->where('transaction_reference', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%")
                      ->orWhere('merchant_name', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate($request->per_page ?? 20);

        return response()->json([
            'status' => 'success',
            'data' => [
                'transactions' => $transactions,
                'summary' => [
                    'total_credits' => $user->transactions()->where('type', 'credit')->where('status', 'completed')->sum('amount'),
                    'total_debits' => $user->transactions()->where('type', 'debit')->where('status', 'completed')->sum('amount'),
                    'pending_transactions' => $user->transactions()->where('status', 'pending')->count(),
                ]
            ]
        ]);
    }

    public function show(Request $request, $id)
    {
        $user = $request->user();
        $transaction = $user->transactions()
            ->with(['fromAccount', 'toAccount'])
            ->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => [
                'transaction' => $transaction,
            ]
        ]);
    }

    public function transfer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'from_account_id' => 'required|exists:accounts,id',
            'to_account_id' => 'required|exists:accounts,id',
            'amount' => 'required|numeric|min:0.01|max:10000000',
            'description' => 'nullable|string|max:255',
            'category' => 'nullable|in:transfer,payment,salary,investment,loan,bill_payment,subscription,shopping,food,transport,entertainment,healthcare,education,other',
            'save_beneficiary' => 'boolean',
            'beneficiary_name' => 'required_if:save_beneficiary,true|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();

        // Validate accounts belong to user
        $fromAccount = $user->accounts()->findOrFail($request->from_account_id);
        $toAccount = Account::findOrFail($request->to_account_id);

        // Check if transferring to same account
        if ($fromAccount->id === $toAccount->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot transfer to the same account'
            ], 400);
        }

        // Check currency compatibility
        if ($fromAccount->currency !== $toAccount->currency) {
            return response()->json([
                'status' => 'error',
                'message' => 'Currency mismatch. Cannot transfer between accounts with different currencies.'
            ], 400);
        }

        try {
            DB::beginTransaction();

            $transaction = Transaction::create([
                'transaction_reference' => 'TRF' . strtoupper(Str::random(10)),
                'from_account_id' => $fromAccount->id,
                'to_account_id' => $toAccount->id,
                'user_id' => $user->id,
                'type' => 'transfer',
                'category' => $request->category ?? 'transfer',
                'amount' => $request->amount,
                'currency' => $fromAccount->currency,
                'description' => $request->description ?? "Transfer to {$toAccount->account_name}",
                'status' => 'pending',
                'ip_address' => $request->ip(),
                'device_info' => $request->userAgent(),
            ]);

            // Process the transaction
            if ($transaction->process()) {
                // Save beneficiary if requested
                if ($request->boolean('save_beneficiary') && $toAccount->user_id !== $user->id) {
                    Beneficiary::updateOrCreate([
                        'user_id' => $user->id,
                        'account_number' => $toAccount->account_number,
                    ], [
                        'beneficiary_name' => $request->beneficiary_name,
                        'bank_name' => $toAccount->bank_name,
                        'beneficiary_type' => 'internal',
                        'currency' => $toAccount->currency,
                    ]);
                }

                DB::commit();

                return response()->json([
                    'status' => 'success',
                    'message' => 'Transfer successful',
                    'data' => [
                        'transaction' => $transaction->load(['fromAccount', 'toAccount']),
                    ]
                ]);
            } else {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Transfer failed. Please try again.'
                ], 500);
            }

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Transfer failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function externalTransfer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'from_account_id' => 'required|exists:accounts,id',
            'beneficiary_id' => 'required_without:account_details|exists:beneficiaries,id',
            'account_details' => 'required_without:beneficiary_id|array',
            'account_details.account_number' => 'required_without:beneficiary_id|string|max:50',
            'account_details.bank_name' => 'required_without:beneficiary_id|string|max:255',
            'account_details.account_name' => 'required_without:beneficiary_id|string|max:255',
            'account_details.routing_number' => 'nullable|string|max:50',
            'account_details.swift_code' => 'nullable|string|max:50',
            'amount' => 'required|numeric|min:0.01|max:10000000',
            'description' => 'nullable|string|max:255',
            'category' => 'nullable|in:transfer,payment,salary,investment,loan,bill_payment,subscription,shopping,food,transport,entertainment,healthcare,education,other',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();
        $fromAccount = $user->accounts()->findOrFail($request->from_account_id);

        // Get beneficiary details
        if ($request->filled('beneficiary_id')) {
            $beneficiary = $user->beneficiaries()->findOrFail($request->beneficiary_id);
        } else {
            $beneficiary = (object) $request->account_details;
        }

        try {
            DB::beginTransaction();

            $transaction = Transaction::create([
                'transaction_reference' => 'EXT' . strtoupper(Str::random(10)),
                'from_account_id' => $fromAccount->id,
                'user_id' => $user->id,
                'type' => 'transfer',
                'category' => $request->category ?? 'transfer',
                'amount' => $request->amount,
                'currency' => $fromAccount->currency,
                'description' => $request->description ?? "External transfer to {$beneficiary->account_name}",
                'merchant_name' => $beneficiary->bank_name,
                'status' => 'pending',
                'ip_address' => $request->ip(),
                'device_info' => $request->userAgent(),
                'metadata' => [
                    'beneficiary_account_number' => $beneficiary->account_number,
                    'beneficiary_bank_name' => $beneficiary->bank_name,
                    'beneficiary_account_name' => $beneficiary->account_name,
                    'routing_number' => $beneficiary->routing_number ?? null,
                    'swift_code' => $beneficiary->swift_code ?? null,
                ],
            ]);

            // Process the transaction
            if ($transaction->process()) {
                DB::commit();

                return response()->json([
                    'status' => 'success',
                    'message' => 'External transfer initiated successfully',
                    'data' => [
                        'transaction' => $transaction->load(['fromAccount']),
                    ]
                ]);
            } else {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'External transfer failed. Please try again.'
                ], 500);
            }

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'External transfer failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function deposit(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'to_account_id' => 'required|exists:accounts,id',
            'amount' => 'required|numeric|min:0.01|max:10000000',
            'description' => 'nullable|string|max:255',
            'payment_method' => 'required|in:cash,check,bank_transfer,card',
            'reference_number' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();
        $toAccount = $user->accounts()->findOrFail($request->to_account_id);

        try {
            DB::beginTransaction();

            $transaction = Transaction::create([
                'transaction_reference' => 'DEP' . strtoupper(Str::random(10)),
                'to_account_id' => $toAccount->id,
                'user_id' => $user->id,
                'type' => 'deposit',
                'category' => 'other',
                'amount' => $request->amount,
                'currency' => $toAccount->currency,
                'description' => $request->description ?? "Deposit via {$request->payment_method}",
                'payment_method' => $request->payment_method,
                'external_reference' => $request->reference_number,
                'status' => 'pending',
                'ip_address' => $request->ip(),
                'device_info' => $request->userAgent(),
            ]);

            // Process the transaction
            if ($transaction->process()) {
                DB::commit();

                return response()->json([
                    'status' => 'success',
                    'message' => 'Deposit successful',
                    'data' => [
                        'transaction' => $transaction->load(['toAccount']),
                    ]
                ]);
            } else {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Deposit failed. Please try again.'
                ], 500);
            }

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Deposit failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function withdraw(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'from_account_id' => 'required|exists:accounts,id',
            'amount' => 'required|numeric|min:0.01|max:10000000',
            'description' => 'nullable|string|max:255',
            'withdrawal_method' => 'required|in:atm,bank_teller,card',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();
        $fromAccount = $user->accounts()->findOrFail($request->from_account_id);

        try {
            DB::beginTransaction();

            $transaction = Transaction::create([
                'transaction_reference' => 'WTH' . strtoupper(Str::random(10)),
                'from_account_id' => $fromAccount->id,
                'user_id' => $user->id,
                'type' => 'withdrawal',
                'category' => 'other',
                'amount' => $request->amount,
                'currency' => $fromAccount->currency,
                'description' => $request->description ?? "Withdrawal via {$request->withdrawal_method}",
                'payment_method' => $request->withdrawal_method,
                'status' => 'pending',
                'ip_address' => $request->ip(),
                'device_info' => $request->userAgent(),
            ]);

            // Process the transaction
            if ($transaction->process()) {
                DB::commit();

                return response()->json([
                    'status' => 'success',
                    'message' => 'Withdrawal successful',
                    'data' => [
                        'transaction' => $transaction->load(['fromAccount']),
                    ]
                ]);
            } else {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Withdrawal failed. Please try again.'
                ], 500);
            }

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Withdrawal failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function reverse(Request $request, $id)
    {
        $user = $request->user();
        $transaction = $user->transactions()->findOrFail($id);

        if (!$transaction->canBeReversed()) {
            return response()->json([
                'status' => 'error',
                'message' => 'This transaction cannot be reversed'
            ], 400);
        }

        try {
            if ($transaction->reverse()) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Transaction reversed successfully',
                    'data' => [
                        'transaction' => $transaction,
                    ]
                ]);
            } else {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to reverse transaction'
                ], 500);
            }
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Transaction reversal failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function receipt(Request $request, $id)
    {
        $user = $request->user();
        $transaction = $user->transactions()
            ->with(['fromAccount', 'toAccount'])
            ->findOrFail($id);

        if ($request->format === 'pdf') {
            $pdf = \PDF::loadView('receipts.transaction', ['transaction' => $transaction]);
            return $pdf->download("receipt_{$transaction->transaction_reference}.pdf");
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'transaction' => $transaction,
            ]
        ]);
    }
}
