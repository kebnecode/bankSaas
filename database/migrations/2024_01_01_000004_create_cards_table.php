<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('account_id')->constrained()->onDelete('cascade');
            $table->string('card_number_last4');
            $table->string('card_brand'); // visa, mastercard, verve, amex
            $table->string('card_type'); // credit, debit, virtual
            $table->string('cardholder_name');
            $table->string('expiry_month');
            $table->string('expiry_year');
            $table->string('cvv_last4')->nullable();
            $table->enum('status', ['active', 'inactive', 'blocked', 'expired', 'cancelled'])->default('active');
            $table->boolean('is_virtual')->default(false);
            $table->boolean('is_default')->default(false);
            $table->decimal('daily_spending_limit', 15, 2)->default(1000);
            $table->decimal('monthly_spending_limit', 15, 2)->default(10000);
            $table->boolean('online_payments_enabled')->default(true);
            $table->boolean('international_payments_enabled')->default(true);
            $table->boolean('contactless_enabled')->default(true);
            $table->json('allowed_countries')->nullable();
            $table->json('blocked_merchants')->nullable();
            $table->string('pin_hash')->nullable();
            $table->integer('failed_pin_attempts')->default(0);
            $table->timestamp('pin_locked_until')->nullable();
            $table->string('stripe_card_id')->nullable();
            $table->string('paystack_card_id')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cards');
    }
};
