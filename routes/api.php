<?php

use App\Http\Controllers\Api\BankAccountController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\SepayWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['api.key'])->group(function () {
    Route::post('orders', [OrderController::class, 'store'])
        ->middleware(['throttle:orders-create', 'api.idempotent']);
    Route::get('orders/{id}', [OrderController::class, 'show'])
        ->middleware('throttle:orders-read');
    Route::post('orders/{id}/cancel', [OrderController::class, 'cancel']);

    Route::get('bank-accounts', [BankAccountController::class, 'index']);
});

Route::post('webhooks/sepay', [SepayWebhookController::class, 'store'])
    ->middleware('sepay.webhook');
