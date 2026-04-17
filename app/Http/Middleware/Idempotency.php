<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class Idempotency
{
    private const TTL_SECONDS = 600;

    public function handle(Request $request, Closure $next): Response
    {
        $merchant = $request->attributes->get('merchant');
        $orderCode = $request->input('order_code');

        if (! $merchant || ! $orderCode) {
            return $next($request);
        }

        $cacheKey = sprintf('idempotency:merchant:%d:order:%s', $merchant->id, $orderCode);

        if ($cached = Cache::get($cacheKey)) {
            return response()->json($cached['body'], $cached['status'])
                ->header('X-Idempotent-Replay', 'true');
        }

        $response = $next($request);

        if ($response->getStatusCode() < 400) {
            Cache::put($cacheKey, [
                'status' => $response->getStatusCode(),
                'body' => json_decode($response->getContent(), true),
            ], self::TTL_SECONDS);
        }

        return $response;
    }
}
