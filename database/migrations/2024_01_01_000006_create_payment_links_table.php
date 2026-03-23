<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('account_id')->constrained()->onDelete('cascade');
            $table->string('link_reference')->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->decimal('amount', 15, 2);
            $table->enum('currency', ['USD', 'EUR', 'GBP', 'NGN', 'GHS', 'KES', 'ZAR'])->default('USD');
            $table->boolean('fixed_amount')->default(true);
            $table->decimal('min_amount', 15, 2)->nullable();
            $table->decimal('max_amount', 15, 2)->nullable();
            $table->enum('status', ['active', 'inactive', 'expired'])->default('active');
            $table->boolean('require_customer_details')->default(false);
            $table->boolean('send_receipt')->default(true);
            $table->string('success_url')->nullable();
            $table->string('failure_url')->nullable();
            $table->string('webhook_url')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->integer('max_payments')->nullable();
            $table->integer('current_payments')->default(0);
            $table->decimal('total_amount_received', 15, 2)->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_links');
    }
};
