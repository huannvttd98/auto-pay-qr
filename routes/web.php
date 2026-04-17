<?php

use App\Http\Controllers\PaymentLinkController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect('/up'));

Route::get('/p/{id}', [PaymentLinkController::class, 'show'])->name('payment-link.show');
Route::get('/p/{id}/status', [PaymentLinkController::class, 'status'])->name('payment-link.status');
