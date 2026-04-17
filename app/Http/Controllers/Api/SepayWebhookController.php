<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessTransactionJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SepayWebhookController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $payload = $request->all();

        Log::channel('webhook')->info('SePay webhook received', [
            'id' => $payload['id'] ?? null,
            'reference' => $payload['referenceCode'] ?? null,
            'account' => $payload['accountNumber'] ?? null,
            'amount' => $payload['transferAmount'] ?? null,
            'type' => $payload['transferType'] ?? null,
        ]);

        ProcessTransactionJob::dispatch($payload);

        return response()->json(['ok' => true]);
    }
}
