<?php

namespace App\Providers;

use App\Models\Merchant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('orders-create', function (Request $request) {
            return $this->perMerchantLimit($request, 60);
        });

        RateLimiter::for('orders-read', function (Request $request) {
            return $this->perMerchantLimit($request, 300);
        });
    }

    private function perMerchantLimit(Request $request, int $perMinute): Limit
    {
        /** @var Merchant|null $merchant */
        $merchant = $request->attributes->get('merchant');
        $key = $merchant ? 'merchant:' . $merchant->id : 'ip:' . $request->ip();

        return Limit::perMinute($perMinute)->by($key);
    }
}
