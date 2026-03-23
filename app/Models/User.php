<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'password',
        'avatar',
        'date_of_birth',
        'gender',
        'address',
        'city',
        'state',
        'country',
        'postal_code',
        'id_type',
        'id_number',
        'id_document',
        'kyc_status',
        'status',
        'two_factor_enabled',
        'two_factor_secret',
        'last_login_at',
        'last_login_ip',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'phone_verified_at' => 'datetime',
        'date_of_birth' => 'date',
        'last_login_at' => 'datetime',
        'two_factor_enabled' => 'boolean',
        'kyc_status' => 'string',
        'status' => 'string',
    ];

    public function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    public function getAvatarUrlAttribute(): string
    {
        if ($this->avatar) {
            return asset('storage/avatars/' . $this->avatar);
        }
        
        return 'https://ui-avatars.com/api/?name=' . urlencode($this->full_name) . '&color=7F9CF5&background=EBF4FF';
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    public function primaryAccount(): HasOne
    {
        return $this->hasOne(Account::class)->where('is_primary', true);
    }

    public function cards(): HasMany
    {
        return $this->hasMany(Card::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function beneficiaries(): HasMany
    {
        return $this->hasMany(Beneficiary::class);
    }

    public function paymentLinks(): HasMany
    {
        return $this->hasMany(PaymentLink::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function settings(): HasMany
    {
        return $this->hasMany(Setting::class);
    }

    public function isKycVerified(): bool
    {
        return $this->kyc_status === 'verified';
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function generateAccountNumber(): string
    {
        do {
            $accountNumber = '6' . str_pad(mt_rand(1, 999999999), 9, '0', STR_PAD_LEFT);
        } while (self::where('account_number', $accountNumber)->exists());
        
        return $accountNumber;
    }

    public function sendTwoFactorCode(): void
    {
        $code = rand(100000, 999999);
        session(['two_factor_code' => $code, 'two_factor_expires_at' => now()->addMinutes(10)]);
    }

    public function verifyTwoFactorCode(string $code): bool
    {
        return session('two_factor_code') === $code && 
               now()->lessThan(session('two_factor_expires_at'));
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($user) {
            $user->uuid = Str::uuid();
        });

        static::updated(function ($user) {
            if ($user->wasChanged(['email', 'phone', 'password'])) {
                AuditLog::create([
                    'user_id' => $user->id,
                    'action' => 'profile_updated',
                    'resource_type' => 'user',
                    'resource_id' => $user->id,
                    'old_values' => $user->getOriginal(),
                    'new_values' => $user->getDirty(),
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                ]);
            }
        });
    }
}
