<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class SepayWebhookAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $expectedKey = config('autopay.sepay.webhook_api_key');
        if (! $expectedKey) {
            Log::channel('webhook')->error('SEPAY_WEBHOOK_API_KEY is not configured');
            return response()->json(['error' => 'server_misconfigured'], 500);
        }

        $header = (string) $request->header('Authorization', '');
        if (! preg_match('/^Apikey\s+(.+)$/i', $header, $m) || ! hash_equals($expectedKey, trim($m[1]))) {
            Log::channel('webhook')->warning('SePay webhook rejected: bad apikey', [
                'ip' => $request->ip(),
                'has_header' => $header !== '',
            ]);
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $allowlist = config('autopay.sepay.ip_allowlist', []);
        if (! empty($allowlist) && ! in_array($request->ip(), $allowlist, true)) {
            Log::channel('webhook')->warning('SePay webhook rejected: IP not allowed', ['ip' => $request->ip()]);
            return response()->json(['error' => 'forbidden'], 403);
        }

        return $next($request);
    }
}
