<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('bank_code', 16);
            $table->string('account_number', 32);
            $table->string('account_name', 128);
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->unsignedInteger('priority')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['bank_code', 'account_number']);
            $table->index(['status', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_accounts');
    }
};
