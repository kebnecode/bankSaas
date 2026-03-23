<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('account_number')->unique();
            $table->string('account_name');
            $table->enum('account_type', ['savings', 'current', 'fixed_deposit', 'business', 'joint']);
            $table->enum('currency', ['USD', 'EUR', 'GBP', 'NGN', 'GHS', 'KES', 'ZAR'])->default('USD');
            $table->decimal('balance', 15, 2)->default(0);
            $table->decimal('available_balance', 15, 2)->default(0);
            $table->decimal('frozen_balance', 15, 2)->default(0);
            $table->enum('status', ['active', 'inactive', 'frozen', 'closed'])->default('active');
            $table->string('bank_name')->default('BankSaaS');
            $table->string('branch_name')->nullable();
            $table->string('swift_code')->nullable();
            $table->string('iban')->nullable();
            $table->string('routing_number')->nullable();
            $table->decimal('daily_transaction_limit', 15, 2)->default(10000);
            $table->decimal('monthly_transaction_limit', 15, 2)->default(100000);
            $table->decimal('daily_withdrawal_limit', 15, 2)->default(5000);
            $table->decimal('monthly_withdrawal_limit', 15, 2)->default(50000);
            $table->boolean('overdraft_enabled')->default(false);
            $table->decimal('overdraft_limit', 15, 2)->default(0);
            $table->decimal('interest_rate', 5, 2)->default(0);
            $table->date('interest_calculation_date')->nullable();
            $table->timestamp('last_transaction_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
