<?php

namespace App\Console\Commands;

use App\Jobs\SendCallbackJob;
use App\Models\Callback;
use App\Models\PaymentOrder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrdersExpireCommand extends Command
{
    protected $signature = 'orders:expire {--dry-run : Report what would change without saving}';

    protected $description = 'Mark pending orders past their expires_at as expired and schedule callbacks';

    public function handle(): int
    {
        $query = PaymentOrder::where('status', PaymentOrder::STATUS_PENDING)
            ->where('expires_at', '<=', now());

        $count = $query->count();
        if ($count === 0) {
            $this->line('No expired orders found.');
            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->info("Would expire {$count} orders.");
            return self::SUCCESS;
        }

        $callbackIds = [];

        DB::transaction(function () use ($query, &$callbackIds) {
            $orders = $query->lockForUpdate()->get();
            foreach ($orders as $order) {
                $order->forceFill(['status' => PaymentOrder::STATUS_EXPIRED])->save();
                $callback = Callback::create([
                    'order_id' => $order->id,
                    'event_type' => Callback::EVENT_ORDER_EXPIRED,
                    'payload' => [
                        'event' => Callback::EVENT_ORDER_EXPIRED,
                        'order_id' => $order->id,
                        'order_code' => $order->order_code,
                        'timestamp' => now()->timestamp,
                    ],
                    'status' => Callback::STATUS_PENDING,
                ]);
                $callbackIds[] = $callback->id;
            }
        });

        foreach ($callbackIds as $id) {
            SendCallbackJob::dispatch($id);
        }

        Log::channel('payment')->info('Expired orders batch', ['count' => $count]);
        $this->info("Expired {$count} orders.");

        return self::SUCCESS;
    }
}
