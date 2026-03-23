<?php

namespace App\Http\Controllers\Banking;

use App\Http\Controllers\Controller;
use App\Models\PaymentLink;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

class PaymentLinkController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        
        $paymentLinks = $user->paymentLinks()
            ->with('account')
            ->when($request->search, function($query, $search) {
                $query->where(function($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%")
                      ->orWhere('link_reference', 'like', "%{$search}%");
                });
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
            ->latest()
            ->paginate($request->per_page ?? 20);

        return response()->json([
            'status' => 'success',
            'data' => [
                'payment_links' => $paymentLinks,
                'total_amount_received' => $user->paymentLinks()->sum('total_amount_received'),
                'active_links' => $user->paymentLinks()->where('status', 'active')->count(),
            ]
        ]);
    }

    public function show(Request $request, $id)
    {
        $user = $request->user();
        $paymentLink = $user->paymentLinks()
            ->with(['account', 'transactions' => function($query) {
                $query->latest()->limit(10);
            }])
            ->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => [
                'payment_link' => $paymentLink,
            ]
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'account_id' => 'required|exists:accounts,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'amount' => 'required|numeric|min:0.01|max:10000000',
            'currency' => 'required|in:USD,EUR,GBP,NGN,GHS,KES,ZAR',
            'fixed_amount' => 'boolean',
            'min_amount' => 'nullable|required_if:fixed_amount,false|numeric|min:0.01|max:10000000',
            'max_amount' => 'nullable|required_if:fixed_amount,false|numeric|min:0.01|max:10000000',
            'require_customer_details' => 'boolean',
            'send_receipt' => 'boolean',
            'success_url' => 'nullable|url|max:500',
            'failure_url' => 'nullable|url|max:500',
            'webhook_url' => 'nullable|url|max:500',
            'expires_at' => 'nullable|date|after:now',
            'max_payments' => 'nullable|integer|min:1|max:10000',
            'metadata' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();
        $account = $user->accounts()->findOrFail($request->account_id);

        // Validate currency match
        if ($account->currency !== $request->currency) {
            return response()->json([
                'status' => 'error',
                'message' => 'Currency mismatch between account and payment link'
            ], 400);
        }

        try {
            DB::beginTransaction();

            $paymentLink = $user->paymentLinks()->create([
                'account_id' => $account->id,
                'link_reference' => 'PAY' . strtoupper(Str::random(12)),
                'title' => $request->title,
                'description' => $request->description,
                'amount' => $request->amount,
                'currency' => $request->currency,
                'fixed_amount' => $request->boolean('fixed_amount', true),
                'min_amount' => $request->min_amount,
                'max_amount' => $request->max_amount,
                'status' => 'active',
                'require_customer_details' => $request->boolean('require_customer_details', false),
                'send_receipt' => $request->boolean('send_receipt', true),
                'success_url' => $request->success_url,
                'failure_url' => $request->failure_url,
                'webhook_url' => $request->webhook_url,
                'expires_at' => $request->expires_at,
                'max_payments' => $request->max_payments,
                'metadata' => $request->metadata,
            ]);

            DB::commit();

            // Log payment link creation
            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'payment_link_created',
                'resource_type' => 'payment_link',
                'resource_id' => $paymentLink->id,
                'description' => "Created payment link: {$request->title}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'risk_level' => 'low',
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Payment link created successfully',
                'data' => [
                    'payment_link' => $paymentLink->load('account'),
                    'payment_url' => url("/pay/{$paymentLink->link_reference}"),
                ]
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to create payment link',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string|max:1000',
            'amount' => 'sometimes|numeric|min:0.01|max:10000000',
            'require_customer_details' => 'boolean',
            'send_receipt' => 'boolean',
            'success_url' => 'nullable|url|max:500',
            'failure_url' => 'nullable|url|max:500',
            'webhook_url' => 'nullable|url|max:500',
            'expires_at' => 'nullable|date|after:now',
            'max_payments' => 'nullable|integer|min:1|max:10000',
            'metadata' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();
        $paymentLink = $user->paymentLinks()->findOrFail($id);

        try {
            $paymentLink->update($request->only([
                'title',
                'description',
                'amount',
                'require_customer_details',
                'send_receipt',
                'success_url',
                'failure_url',
                'webhook_url',
                'expires_at',
                'max_payments',
                'metadata',
            ]));

            return response()->json([
                'status' => 'success',
                'message' => 'Payment link updated successfully',
                'data' => [
                    'payment_link' => $paymentLink,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update payment link',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function deactivate(Request $request, $id)
    {
        $user = $request->user();
        $paymentLink = $user->paymentLinks()->findOrFail($id);

        if ($paymentLink->status === 'inactive') {
            return response()->json([
                'status' => 'error',
                'message' => 'Payment link is already inactive'
            ], 400);
        }

        $paymentLink->update(['status' => 'inactive']);

        return response()->json([
            'status' => 'success',
            'message' => 'Payment link deactivated successfully'
        ]);
    }

    public function showPublic(Request $request, $linkReference)
    {
        $paymentLink = PaymentLink::where('link_reference', $linkReference)
            ->where('status', 'active')
            ->with('account.user')
            ->first();

        if (!$paymentLink) {
            abort(404, 'Payment link not found or inactive');
        }

        // Check if expired
        if ($paymentLink->expires_at && now()->greaterThan($paymentLink->expires_at)) {
            abort(410, 'Payment link has expired');
        }

        // Check if max payments reached
        if ($paymentLink->max_payments && $paymentLink->current_payments >= $paymentLink->max_payments) {
            abort(410, 'Payment link has reached maximum number of payments');
        }

        return view('payment-links.public', compact('paymentLink'));
    }

    public function processPayment(Request $request, $linkReference)
    {
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:0.01',
            'customer_name' => 'required|string|max:255',
            'customer_email' => 'required|email|max:255',
            'customer_phone' => 'nullable|string|max:20',
            'payment_method' => 'required|in:card,bank_transfer,mobile_money',
            'card_number' => 'required_if:payment_method,card|string|max:19',
            'card_expiry' => 'required_if:payment_method,card|string|max:7',
            'card_cvv' => 'required_if:payment_method,card|string|max:4',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $paymentLink = PaymentLink::where('link_reference', $linkReference)
            ->where('status', 'active')
            ->first();

        if (!$paymentLink) {
            return response()->json([
                'status' => 'error',
                'message' => 'Payment link not found or inactive'
            ], 404);
        }

        // Validate amount
        if ($paymentLink->fixed_amount) {
            if (abs($request->amount - $paymentLink->amount) > 0.01) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Invalid amount'
                ], 400);
            }
        } else {
            if ($request->amount < $paymentLink->min_amount || $request->amount > $paymentLink->max_amount) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Amount is outside the allowed range'
                ], 400);
            }
        }

        try {
            DB::beginTransaction();

            // Create transaction
            $transaction = Transaction::create([
                'transaction_reference' => 'PAY' . strtoupper(Str::random(10)),
                'to_account_id' => $paymentLink->account_id,
                'user_id' => $paymentLink->user_id,
                'type' => 'payment',
                'category' => 'other',
                'amount' => $request->amount,
                'currency' => $paymentLink->currency,
                'description' => "Payment for: {$paymentLink->title}",
                'merchant_name' => $request->customer_name,
                'payment_method' => $request->payment_method,
                'status' => 'pending',
                'ip_address' => $request->ip(),
                'device_info' => $request->userAgent(),
                'metadata' => [
                    'payment_link_id' => $paymentLink->id,
                    'payment_link_reference' => $paymentLink->link_reference,
                    'customer_email' => $request->customer_email,
                    'customer_phone' => $request->customer_phone,
                ],
            ]);

            // Process payment based on method
            $paymentProcessed = $this->processPaymentMethod($request, $transaction);

            if ($paymentProcessed) {
                // Update payment link
                $paymentLink->increment('current_payments');
                $paymentLink->increment('total_amount_received', $request->amount);

                DB::commit();

                return response()->json([
                    'status' => 'success',
                    'message' => 'Payment processed successfully',
                    'data' => [
                        'transaction' => $transaction,
                        'redirect_url' => $paymentLink->success_url ?: route('payment.success'),
                    ]
                ]);
            } else {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Payment processing failed'
                ], 500);
            }

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Payment processing failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    private function processPaymentMethod(Request $request, Transaction $transaction): bool
    {
        switch ($request->payment_method) {
            case 'card':
                return $this->processCardPayment($request, $transaction);
            case 'bank_transfer':
                return $this->processBankTransfer($request, $transaction);
            case 'mobile_money':
                return $this->processMobileMoney($request, $transaction);
            default:
                return false;
        }
    }

    private function processCardPayment(Request $request, Transaction $transaction): bool
    {
        // Integrate with payment gateway (Stripe, Paystack, etc.)
        // This is a placeholder implementation
        
        // Simulate payment processing
        $transaction->status = 'completed';
        $transaction->completed_at = now();
        $transaction->gateway = 'stripe';
        $transaction->gateway_transaction_id = 'ch_' . Str::random(20);
        $transaction->save();

        // Credit the account
        $transaction->toAccount->updateBalance($transaction->amount, 'credit');

        return true;
    }

    private function processBankTransfer(Request $request, Transaction $transaction): bool
    {
        // Handle bank transfer payments
        $transaction->status = 'pending';
        $transaction->save();

        // In real implementation, you would generate bank transfer instructions
        // and wait for confirmation
        
        return true;
    }

    private function processMobileMoney(Request $request, Transaction $transaction): bool
    {
        // Handle mobile money payments
        $transaction->status = 'completed';
        $transaction->completed_at = now();
        $transaction->gateway = 'mobile_money';
        $transaction->gateway_transaction_id = 'MM_' . Str::random(15);
        $transaction->save();

        // Credit the account
        $transaction->toAccount->updateBalance($transaction->amount, 'credit');

        return true;
    }

    public function analytics(Request $request, $id)
    {
        $user = $request->user();
        $paymentLink = $user->paymentLinks()->findOrFail($id);

        $transactions = Transaction::whereJsonContains('metadata->payment_link_id', $paymentLink->id)
            ->where('status', 'completed')
            ->get();

        $analytics = [
            'total_payments' => $transactions->count(),
            'total_amount' => $transactions->sum('amount'),
            'average_amount' => $transactions->avg('amount'),
            'daily_stats' => $transactions->groupBy(function($transaction) {
                return $transaction->created_at->format('Y-m-d');
            })->map(function($dayTransactions) {
                return [
                    'count' => $dayTransactions->count(),
                    'amount' => $dayTransactions->sum('amount'),
                ];
            }),
            'payment_methods' => $transactions->groupBy('payment_method')->map(function($methodTransactions) {
                return [
                    'count' => $methodTransactions->count(),
                    'amount' => $methodTransactions->sum('amount'),
                ];
            }),
        ];

        return response()->json([
            'status' => 'success',
            'data' => [
                'payment_link' => $paymentLink,
                'analytics' => $analytics,
            ]
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'confirmation' => 'required|accepted',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();
        $paymentLink = $user->paymentLinks()->findOrFail($id);

        try {
            $title = $paymentLink->title;
            $paymentLink->delete();

            // Log payment link deletion
            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'payment_link_deleted',
                'resource_type' => 'payment_link',
                'resource_id' => $paymentLink->id,
                'description' => "Deleted payment link: {$title}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'risk_level' => 'low',
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Payment link deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to delete payment link',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
