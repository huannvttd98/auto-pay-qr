<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Models\Merchant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiKeyAuth
{
    private const TIMESTAMP_SKEW_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('X-API-Key');
        $timestamp = $request->header('X-Timestamp');
        $signature = $request->header('X-Signature');

        if (! $key || ! $timestamp || ! $signature) {
            return $this->unauthorized('Missing required headers: X-API-Key, X-Timestamp, X-Signature');
        }

        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > self::TIMESTAMP_SKEW_SECONDS) {
            return $this->unauthorized('Timestamp out of acceptable range');
        }

        $apiKey = ApiKey::where('key', $key)->whereNull('revoked_at')->first();
        if (! $apiKey) {
            return $this->unauthorized('Invalid API key');
        }

        $merchant = $apiKey->merchant;
        if (! $merchant || ! $merchant->isActive()) {
            return $this->unauthorized('Merchant is not active');
        }

        $rawBody = $request->getContent();
        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $apiKey->secret_encrypted);

        if (! hash_equals($expected, strtolower($signature))) {
            return $this->unauthorized('Invalid signature');
        }

        $apiKey->forceFill(['last_used_at' => now()])->saveQuietly();

        $request->attributes->set('merchant', $merchant);
        $request->attributes->set('api_key', $apiKey);

        return $next($request);
    }

    private function unauthorized(string $message): Response
    {
        return response()->json([
            'error' => 'unauthorized',
            'message' => $message,
        ], 401);
    }
}
