<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_reference')->unique();
            $table->foreignId('from_account_id')->nullable()->constrained('accounts')->onDelete('set null');
            $table->foreignId('to_account_id')->nullable()->constrained('accounts')->onDelete('set null');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->enum('type', ['debit', 'credit', 'transfer', 'deposit', 'withdrawal', 'payment', 'refund', 'charge']);
            $table->enum('category', ['transfer', 'payment', 'salary', 'investment', 'loan', 'bill_payment', 'subscription', 'shopping', 'food', 'transport', 'entertainment', 'healthcare', 'education', 'other']);
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3)->default('USD');
            $table->decimal('exchange_rate', 10, 6)->default(1);
            $table->string('description')->nullable();
            $table->string('merchant_name')->nullable();
            $table->string('merchant_category')->nullable();
            $table->enum('status', ['pending', 'processing', 'completed', 'failed', 'reversed', 'cancelled'])->default('pending');
            $table->enum('priority', ['low', 'normal', 'high', 'urgent'])->default('normal');
            $table->boolean('is_recurring')->default(false);
            $table->string('recurring_pattern')->nullable(); // daily, weekly, monthly, yearly
            $table->date('next_recurring_date')->nullable();
            $table->string('external_reference')->nullable();
            $table->string('payment_method')->nullable(); // card, bank_transfer, mobile_money, crypto
            $table->string('gateway')->nullable(); // stripe, paystack, flutterwave, paypal
            $table->string('gateway_transaction_id')->nullable();
            $table->json('metadata')->nullable();
            $table->text('notes')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('device_info')->nullable();
            $table->string('location')->nullable();
            $table->boolean('flagged_as_suspicious')->default(false);
            $table->text('fraud_reason')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
