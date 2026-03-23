<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'transaction_reference',
        'from_account_id',
        'to_account_id',
        'user_id',
        'type',
        'category',
        'amount',
        'currency',
        'exchange_rate',
        'description',
        'merchant_name',
        'merchant_category',
        'status',
        'priority',
        'is_recurring',
        'recurring_pattern',
        'next_recurring_date',
        'external_reference',
        'payment_method',
        'gateway',
        'gateway_transaction_id',
        'metadata',
        'notes',
        'ip_address',
        'device_info',
        'location',
        'flagged_as_suspicious',
        'fraud_reason',
        'processed_at',
        'completed_at',
        'failed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'exchange_rate' => 'decimal:6',
        'is_recurring' => 'boolean',
        'flagged_as_suspicious' => 'boolean',
        'metadata' => 'array',
        'processed_at' => 'datetime',
        'completed_at' => 'datetime',
        'failed_at' => 'datetime',
        'next_recurring_date' => 'date',
        'type' => 'string',
        'category' => 'string',
        'status' => 'string',
        'priority' => 'string',
    ];

    public function fromAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'from_account_id');
    }

    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'to_account_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getFormattedAmountAttribute(): string
    {
        return number_format($this->amount, 2);
    }

    public function getCurrencySymbolAttribute(): string
    {
        $symbols = [
            'USD' => '$',
            'EUR' => '€',
            'GBP' => '£',
            'NGN' => '₦',
            'GHS' => '₵',
            'KES' => 'KSh',
            'ZAR' => 'R',
        ];

        return $symbols[$this->currency] ?? $this->currency;
    }

    public function getTypeLabelAttribute(): string
    {
        $types = [
            'debit' => 'Debit',
            'credit' => 'Credit',
            'transfer' => 'Transfer',
            'deposit' => 'Deposit',
            'withdrawal' => 'Withdrawal',
            'payment' => 'Payment',
            'refund' => 'Refund',
            'charge' => 'Charge',
        ];

        return $types[$this->type] ?? $this->type;
    }

    public function getStatusLabelAttribute(): string
    {
        $statuses = [
            'pending' => 'Pending',
            'processing' => 'Processing',
            'completed' => 'Completed',
            'failed' => 'Failed',
            'reversed' => 'Reversed',
            'cancelled' => 'Cancelled',
        ];

        return $statuses[$this->status] ?? $this->status;
    }

    public function getCategoryLabelAttribute(): string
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

        return $categories[$this->category] ?? $this->category;
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    public function isDebit(): bool
    {
        return in_array($this->type, ['debit', 'transfer', 'withdrawal', 'payment']);
    }

    public function isCredit(): bool
    {
        return in_array($this->type, ['credit', 'deposit', 'refund']);
    }

    public function canBeReversed(): bool
    {
        return $this->isCompleted() && 
               !$this->is_recurring && 
               now()->diffInDays($this->completed_at) <= 30;
    }

    public function process(): bool
    {
        if ($this->status !== 'pending') {
            return false;
        }

        try {
            $this->status = 'processing';
            $this->processed_at = now();
            $this->save();

            // Process the transaction based on type
            switch ($this->type) {
                case 'transfer':
                    return $this->processTransfer();
                case 'deposit':
                    return $this->processDeposit();
                case 'withdrawal':
                    return $this->processWithdrawal();
                case 'payment':
                    return $this->processPayment();
                default:
                    return $this->processDefault();
            }
        } catch (\Exception $e) {
            $this->status = 'failed';
            $this->failed_at = now();
            $this->save();

            // Log the error
            \Log::error('Transaction processing failed', [
                'transaction_id' => $this->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function processTransfer(): bool
    {
        if (!$this->fromAccount || !$this->toAccount) {
            throw new \Exception('Source or destination account not found');
        }

        if (!$this->fromAccount->canDebitAmount($this->amount)) {
            throw new \Exception('Insufficient funds');
        }

        if (!$this->fromAccount->isWithinDailyLimit($this->amount)) {
            throw new \Exception('Daily transaction limit exceeded');
        }

        if (!$this->fromAccount->isWithinMonthlyLimit($this->amount)) {
            throw new \Exception('Monthly transaction limit exceeded');
        }

        // Debit source account
        if (!$this->fromAccount->updateBalance($this->amount, 'debit')) {
            throw new \Exception('Failed to debit source account');
        }

        // Credit destination account
        if (!$this->toAccount->updateBalance($this->amount, 'credit')) {
            // Rollback the debit if credit fails
            $this->fromAccount->updateBalance($this->amount, 'credit');
            throw new \Exception('Failed to credit destination account');
        }

        $this->status = 'completed';
        $this->completed_at = now();
        $this->save();

        // Send notifications
        $this->sendNotifications();

        return true;
    }

    private function processDeposit(): bool
    {
        if (!$this->toAccount) {
            throw new \Exception('Destination account not found');
        }

        if (!$this->toAccount->updateBalance($this->amount, 'credit')) {
            throw new \Exception('Failed to credit account');
        }

        $this->status = 'completed';
        $this->completed_at = now();
        $this->save();

        $this->sendNotifications();

        return true;
    }

    private function processWithdrawal(): bool
    {
        if (!$this->fromAccount) {
            throw new \Exception('Source account not found');
        }

        if (!$this->fromAccount->canDebitAmount($this->amount)) {
            throw new \Exception('Insufficient funds');
        }

        if (!$this->fromAccount->updateBalance($this->amount, 'debit')) {
            throw new \Exception('Failed to debit account');
        }

        $this->status = 'completed';
        $this->completed_at = now();
        $this->save();

        $this->sendNotifications();

        return true;
    }

    private function processPayment(): bool
    {
        if (!$this->fromAccount) {
            throw new \Exception('Source account not found');
        }

        if (!$this->fromAccount->canDebitAmount($this->amount)) {
            throw new \Exception('Insufficient funds');
        }

        if (!$this->fromAccount->updateBalance($this->amount, 'debit')) {
            throw new \Exception('Failed to process payment');
        }

        $this->status = 'completed';
        $this->completed_at = now();
        $this->save();

        $this->sendNotifications();

        return true;
    }

    private function processDefault(): bool
    {
        $this->status = 'completed';
        $this->completed_at = now();
        $this->save();

        $this->sendNotifications();

        return true;
    }

    public function reverse(): bool
    {
        if (!$this->canBeReversed()) {
            return false;
        }

        try {
            if ($this->fromAccount && $this->isDebit()) {
                $this->fromAccount->updateBalance($this->amount, 'credit');
            }

            if ($this->toAccount && $this->isCredit()) {
                $this->toAccount->updateBalance($this->amount, 'debit');
            }

            $this->status = 'reversed';
            $this->save();

            // Create reversal transaction
            Transaction::create([
                'transaction_reference' => 'REV-' . $this->transaction_reference,
                'from_account_id' => $this->to_account_id,
                'to_account_id' => $this->from_account_id,
                'user_id' => $this->user_id,
                'type' => 'refund',
                'category' => 'other',
                'amount' => $this->amount,
                'currency' => $this->currency,
                'description' => "Reversal of transaction {$this->transaction_reference}",
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            return true;
        } catch (\Exception $e) {
            \Log::error('Transaction reversal failed', [
                'transaction_id' => $this->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function sendNotifications(): void
    {
        // Send notification to user
        $this->user->notifications()->create([
            'type' => 'transaction',
            'title' => 'Transaction ' . ucfirst($this->status),
            'message' => "Your {$this->type} of {$this->currency_symbol}{$this->formatted_amount} has been {$this->status}.",
            'channel' => 'in_app',
            'status' => 'sent',
            'recipient' => $this->user->email,
        ]);

        // Send email notification
        // Send SMS notification
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($transaction) {
            if (empty($transaction->transaction_reference)) {
                $transaction->transaction_reference = 'TXN' . strtoupper(Str::random(12));
            }
        });

        static::created(function ($transaction) {
            AuditLog::create([
                'user_id' => $transaction->user_id,
                'action' => 'transaction_created',
                'resource_type' => 'transaction',
                'resource_id' => $transaction->id,
                'new_values' => $transaction->getAttributes(),
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });
    }
}
