<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Account extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'account_number',
        'account_name',
        'account_type',
        'currency',
        'balance',
        'available_balance',
        'frozen_balance',
        'status',
        'bank_name',
        'branch_name',
        'swift_code',
        'iban',
        'routing_number',
        'daily_transaction_limit',
        'monthly_transaction_limit',
        'daily_withdrawal_limit',
        'monthly_withdrawal_limit',
        'overdraft_enabled',
        'overdraft_limit',
        'interest_rate',
        'interest_calculation_date',
        'last_transaction_at',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'available_balance' => 'decimal:2',
        'frozen_balance' => 'decimal:2',
        'daily_transaction_limit' => 'decimal:2',
        'monthly_transaction_limit' => 'decimal:2',
        'daily_withdrawal_limit' => 'decimal:2',
        'monthly_withdrawal_limit' => 'decimal:2',
        'overdraft_limit' => 'decimal:2',
        'interest_rate' => 'decimal:2',
        'interest_calculation_date' => 'date',
        'last_transaction_at' => 'datetime',
        'overdraft_enabled' => 'boolean',
        'status' => 'string',
        'account_type' => 'string',
        'currency' => 'string',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'from_account_id')
            ->orWhere('to_account_id', $this->id);
    }

    public function sentTransactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'from_account_id');
    }

    public function receivedTransactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'to_account_id');
    }

    public function cards(): HasMany
    {
        return $this->hasMany(Card::class);
    }

    public function paymentLinks(): HasMany
    {
        return $this->hasMany(PaymentLink::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isFrozen(): bool
    {
        return $this->status === 'frozen';
    }

    public function canDebitAmount(float $amount): bool
    {
        return $this->available_balance >= $amount || 
               ($this->overdraft_enabled && $this->available_balance + $this->overdraft_limit >= $amount);
    }

    public function getFormattedBalanceAttribute(): string
    {
        return number_format($this->balance, 2);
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

    public function getAccountTypeLabelAttribute(): string
    {
        $types = [
            'savings' => 'Savings Account',
            'current' => 'Current Account',
            'fixed_deposit' => 'Fixed Deposit',
            'business' => 'Business Account',
            'joint' => 'Joint Account',
        ];

        return $types[$this->account_type] ?? $this->account_type;
    }

    public function updateBalance(float $amount, string $type = 'credit'): bool
    {
        if ($type === 'debit') {
            if (!$this->canDebitAmount($amount)) {
                return false;
            }
            $this->balance -= $amount;
            $this->available_balance -= $amount;
        } else {
            $this->balance += $amount;
            $this->available_balance += $amount;
        }

        $this->last_transaction_at = now();
        return $this->save();
    }

    public function freezeAmount(float $amount): bool
    {
        if ($this->available_balance < $amount) {
            return false;
        }

        $this->available_balance -= $amount;
        $this->frozen_balance += $amount;
        return $this->save();
    }

    public function unfreezeAmount(float $amount): bool
    {
        if ($this->frozen_balance < $amount) {
            return false;
        }

        $this->frozen_balance -= $amount;
        $this->available_balance += $amount;
        return $this->save();
    }

    public function getDailyTransactionTotal(): float
    {
        return $this->sentTransactions()
            ->whereDate('created_at', today())
            ->where('status', 'completed')
            ->sum('amount');
    }

    public function getMonthlyTransactionTotal(): float
    {
        return $this->sentTransactions()
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->where('status', 'completed')
            ->sum('amount');
    }

    public function isWithinDailyLimit(float $amount): bool
    {
        $dailyTotal = $this->getDailyTransactionTotal();
        return $dailyTotal + $amount <= $this->daily_transaction_limit;
    }

    public function isWithinMonthlyLimit(float $amount): bool
    {
        $monthlyTotal = $this->getMonthlyTransactionTotal();
        return $monthlyTotal + $amount <= $this->monthly_transaction_limit;
    }

    public function calculateInterest(): float
    {
        if ($this->interest_rate <= 0) {
            return 0;
        }

        $dailyRate = $this->interest_rate / 100 / 365;
        return $this->balance * $dailyRate;
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($account) {
            if (empty($account->account_number)) {
                $account->account_number = $account->user->generateAccountNumber();
            }
        });

        static::updated(function ($account) {
            if ($account->wasChanged(['balance', 'status'])) {
                AuditLog::create([
                    'user_id' => $account->user_id,
                    'action' => 'account_updated',
                    'resource_type' => 'account',
                    'resource_id' => $account->id,
                    'old_values' => $account->getOriginal(),
                    'new_values' => $account->getAttributes(),
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                ]);
            }
        });
    }
}
