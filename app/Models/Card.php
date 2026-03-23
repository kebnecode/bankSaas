<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Card extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'account_id',
        'card_number_last4',
        'card_brand',
        'card_type',
        'cardholder_name',
        'expiry_month',
        'expiry_year',
        'cvv_last4',
        'status',
        'is_virtual',
        'is_default',
        'daily_spending_limit',
        'monthly_spending_limit',
        'online_payments_enabled',
        'international_payments_enabled',
        'contactless_enabled',
        'allowed_countries',
        'blocked_merchants',
        'pin_hash',
        'failed_pin_attempts',
        'pin_locked_until',
        'stripe_card_id',
        'paystack_card_id',
        'last_used_at',
        'expires_at',
    ];

    protected $casts = [
        'is_virtual' => 'boolean',
        'is_default' => 'boolean',
        'online_payments_enabled' => 'boolean',
        'international_payments_enabled' => 'boolean',
        'contactless_enabled' => 'boolean',
        'daily_spending_limit' => 'decimal:2',
        'monthly_spending_limit' => 'decimal:2',
        'failed_pin_attempts' => 'integer',
        'allowed_countries' => 'array',
        'blocked_merchants' => 'array',
        'pin_locked_until' => 'datetime',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
        'status' => 'string',
        'card_brand' => 'string',
        'card_type' => 'string',
    ];

    protected $hidden = [
        'pin_hash',
        'cvv_last4',
        'stripe_card_id',
        'paystack_card_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function getMaskedCardNumberAttribute(): string
    {
        return "**** **** **** {$this->card_number_last4}";
    }

    public function getExpiryDateAttribute(): string
    {
        return str_pad($this->expiry_month, 2, '0', STR_PAD_LEFT) . '/' . substr($this->expiry_year, -2);
    }

    public function getCardBrandLabelAttribute(): string
    {
        $brands = [
            'visa' => 'Visa',
            'mastercard' => 'Mastercard',
            'verve' => 'Verve',
            'amex' => 'American Express',
            'discover' => 'Discover',
            'diners_club' => 'Diners Club',
            'jcb' => 'JCB',
        ];

        return $brands[$this->card_brand] ?? $this->card_brand;
    }

    public function getCardTypeLabelAttribute(): string
    {
        $types = [
            'credit' => 'Credit Card',
            'debit' => 'Debit Card',
            'virtual' => 'Virtual Card',
        ];

        return $types[$this->card_type] ?? $this->card_type;
    }

    public function getStatusLabelAttribute(): string
    {
        $statuses = [
            'active' => 'Active',
            'inactive' => 'Inactive',
            'blocked' => 'Blocked',
            'expired' => 'Expired',
            'cancelled' => 'Cancelled',
        ];

        return $statuses[$this->status] ?? $this->status;
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && !$this->isExpired();
    }

    public function isExpired(): bool
    {
        return now()->greaterThan($this->expires_at);
    }

    public function isBlocked(): bool
    {
        return $this->status === 'blocked' || $this->isPinLocked();
    }

    public function isPinLocked(): bool
    {
        return $this->pin_locked_until && now()->lessThan($this->pin_locked_until);
    }

    public function canMakePayment(float $amount, string $country = null, string $merchant = null): bool
    {
        if (!$this->isActive() || $this->isBlocked()) {
            return false;
        }

        // Check daily spending limit
        $dailySpent = $this->getDailySpending();
        if ($dailySpent + $amount > $this->daily_spending_limit) {
            return false;
        }

        // Check monthly spending limit
        $monthlySpent = $this->getMonthlySpending();
        if ($monthlySpent + $amount > $this->monthly_spending_limit) {
            return false;
        }

        // Check international payments
        if (!$this->international_payments_enabled && $country && $country !== $this->user->country) {
            return false;
        }

        // Check allowed countries
        if ($this->allowed_countries && $country && !in_array($country, $this->allowed_countries)) {
            return false;
        }

        // Check blocked merchants
        if ($this->blocked_merchants && $merchant && in_array($merchant, $this->blocked_merchants)) {
            return false;
        }

        return true;
    }

    public function getDailySpending(): float
    {
        return $this->account->transactions()
            ->where('type', 'payment')
            ->where('status', 'completed')
            ->whereDate('created_at', today())
            ->sum('amount');
    }

    public function getMonthlySpending(): float
    {
        return $this->account->transactions()
            ->where('type', 'payment')
            ->where('status', 'completed')
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->sum('amount');
    }

    public function verifyPin(string $pin): bool
    {
        if ($this->isPinLocked()) {
            return false;
        }

        if (password_verify($pin, $this->pin_hash)) {
            $this->failed_pin_attempts = 0;
            $this->pin_locked_until = null;
            $this->save();
            return true;
        }

        $this->increment('failed_pin_attempts');

        if ($this->failed_pin_attempts >= 3) {
            $this->pin_locked_until = now()->addHours(24);
            $this->save();
        }

        return false;
    }

    public function setPin(string $pin): void
    {
        $this->pin_hash = password_hash($pin, PASSWORD_DEFAULT);
        $this->failed_pin_attempts = 0;
        $this->pin_locked_until = null;
        $this->save();
    }

    public function block(): void
    {
        $this->status = 'blocked';
        $this->save();

        // Send notification to user
        $this->user->notifications()->create([
            'type' => 'security',
            'title' => 'Card Blocked',
            'message' => "Your card ending in {$this->card_number_last4} has been blocked.",
            'channel' => 'in_app',
            'status' => 'sent',
            'recipient' => $this->user->email,
        ]);
    }

    public function unblock(): void
    {
        $this->status = 'active';
        $this->failed_pin_attempts = 0;
        $this->pin_locked_until = null;
        $this->save();

        // Send notification to user
        $this->user->notifications()->create([
            'type' => 'security',
            'title' => 'Card Unblocked',
            'message' => "Your card ending in {$this->card_number_last4} has been unblocked.",
            'channel' => 'in_app',
            'status' => 'sent',
            'recipient' => $this->user->email,
        ]);
    }

    public function setAsDefault(): void
    {
        // Remove default from other cards
        Card::where('user_id', $this->user_id)
            ->where('id', '!=', $this->id)
            ->update(['is_default' => false]);

        $this->is_default = true;
        $this->save();
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($card) {
            if (empty($card->expires_at)) {
                $card->expires_at = \Carbon\Carbon::createFromDate($card->expiry_year, $card->expiry_month, 1)->endOfMonth();
            }
        });

        static::updated(function ($card) {
            if ($card->wasChanged(['status', 'pin_locked_until'])) {
                AuditLog::create([
                    'user_id' => $card->user_id,
                    'action' => 'card_updated',
                    'resource_type' => 'card',
                    'resource_id' => $card->id,
                    'old_values' => $card->getOriginal(),
                    'new_values' => $card->getAttributes(),
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                ]);
            }
        });
    }
}
