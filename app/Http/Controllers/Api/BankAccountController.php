<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use Illuminate\Http\JsonResponse;

class BankAccountController extends Controller
{
    public function index(): JsonResponse
    {
        $banks = BankAccount::where('status', BankAccount::STATUS_ACTIVE)
            ->orderByDesc('priority')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $banks->map(fn ($b) => [
                'id' => $b->id,
                'bank_code' => $b->bank_code,
                'account_number' => $b->account_number,
                'account_name' => $b->account_name,
                'priority' => $b->priority,
            ])->all(),
        ]);
    }
}
