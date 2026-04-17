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
            $table->foreignId('bank_account_id')->constrained();
            $table->string('sepay_ref_id', 64)->unique();
            $table->unsignedBigInteger('amount');
            $table->string('transfer_content', 500);
            $table->timestamp('received_at');
            $table->string('matched_order_id', 40)->nullable();
            $table->json('raw_payload');
            $table->timestamps();

            $table->index('matched_order_id');
            $table->index(['bank_account_id', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
