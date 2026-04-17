<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_orders', function (Blueprint $table) {
            $table->string('id', 40)->primary();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->string('order_code', 64);
            $table->unsignedBigInteger('amount');
            $table->string('transfer_content', 32);
            $table->foreignId('bank_account_id')->constrained();
            $table->enum('status', ['pending', 'matched', 'completed', 'expired', 'cancelled'])->default('pending');
            $table->string('qr_url', 500)->nullable();
            $table->string('callback_url', 500)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('matched_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['merchant_id', 'order_code']);
            $table->index(['status', 'expires_at']);
            $table->index(['bank_account_id', 'transfer_content', 'status']);
            $table->index(['merchant_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_orders');
    }
};
