<?php

namespace App\Console\Commands;

use App\Jobs\SendCallbackJob;
use App\Models\Callback;
use Illuminate\Console\Command;

class CallbacksDispatchCommand extends Command
{
    protected $signature = 'callbacks:dispatch {--limit=200 : Max callbacks to pick per run}';

    protected $description = 'Dispatch pending callbacks whose next_retry_at has elapsed';

    public function handle(): int
    {
        $limit = (int) $this->option('limit');

        $ids = Callback::where('status', Callback::STATUS_PENDING)
            ->where(function ($q) {
                $q->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', now());
            })
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        foreach ($ids as $id) {
            SendCallbackJob::dispatch($id);
        }

        $this->info('Dispatched ' . $ids->count() . ' callback(s).');

        return self::SUCCESS;
    }
}
