<?php

namespace App\Console\Commands;

use App\Jobs\SendCallbackJob;
use App\Models\Callback;
use Illuminate\Console\Command;

class CallbackRetryCommand extends Command
{
    protected $signature = 'callback:retry {id : Callback ID to retry}';

    protected $description = 'Manually re-dispatch a callback (resets status/next_retry_at)';

    public function handle(): int
    {
        $callback = Callback::find($this->argument('id'));
        if (! $callback) {
            $this->error('Callback not found.');
            return self::FAILURE;
        }

        $callback->forceFill([
            'status' => Callback::STATUS_PENDING,
            'next_retry_at' => null,
        ])->save();

        SendCallbackJob::dispatch($callback->id);

        $this->info("Callback #{$callback->id} re-dispatched.");
        return self::SUCCESS;
    }
}
