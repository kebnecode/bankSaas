<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('beneficiaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('beneficiary_name');
            $table->string('account_number');
            $table->string('bank_name');
            $table->string('bank_code')->nullable();
            $table->enum('beneficiary_type', ['internal', 'external', 'international']);
            $table->string('routing_number')->nullable();
            $table->string('swift_code')->nullable();
            $table->string('iban')->nullable();
            $table->enum('currency', ['USD', 'EUR', 'GBP', 'NGN', 'GHS', 'KES', 'ZAR']);
            $table->string('beneficiary_email')->nullable();
            $table->string('beneficiary_phone')->nullable();
            $table->string('beneficiary_address')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->boolean('is_favorite')->default(false);
            $table->decimal('daily_limit', 15, 2)->nullable();
            $table->decimal('monthly_limit', 15, 2)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beneficiaries');
    }
};
