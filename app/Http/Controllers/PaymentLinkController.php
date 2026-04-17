<?php

namespace App\Http\Controllers;

use App\Models\PaymentOrder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

class PaymentLinkController extends Controller
{
    public function show(string $id): View
    {
        $order = PaymentOrder::with('bankAccount')->findOrFail($id);

        return view('payment-link', [
            'order' => $order,
            'bank' => $order->bankAccount,
        ]);
    }

    public function status(string $id): JsonResponse
    {
        $order = PaymentOrder::findOrFail($id);

        return response()->json([
            'status' => $order->status,
            'matched_at' => $order->matched_at?->toIso8601String(),
            'completed_at' => $order->completed_at?->toIso8601String(),
            'expires_at' => $order->expires_at->toIso8601String(),
            'expired' => $order->expires_at->isPast(),
        ]);
    }
}
